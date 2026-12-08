"""
API Routes
──────────
All endpoints are prefixed with /api (set in main.py).

Endpoints:
  GET  /health                                 — DB + config status
  GET  /opportunities                          — list placement drives
  GET  /opportunities/{id}                     — single drive
  GET  /opportunities/{id}/eligibility         — per-student eligibility results
  GET  /opportunities/{id}/statistics          — eligible / ineligible counts
  GET  /opportunities/{id}/interest-summary    — interested / responded counts (NEW)
  GET  /opportunities/{id}/export-excel        — download interested-student Excel (NEW)
  POST /opportunities/{id}/export-interest     — build + email interest report to coordinator (NEW)
  POST /opportunities/{id}/notify-eligible     — (re-)send eligibility emails to eligible students (NEW)
  GET  /opportunities/{id}/report.pdf          — download PDF summary (NEW)
  POST /emails/poll                            — manually trigger inbox poll
  POST /interest/{token}/{yes|no}              — student interest response
  GET  /interest/{token}/{yes|no}              — same (link-click friendly)
  GET  /workflows/{id}                         — workflow run status
  POST /alerts/check                           — manually trigger deadline alert check (NEW)
"""

import hmac as _hmac
from datetime import UTC, datetime

from fastapi import APIRouter, Depends, HTTPException, Query
from fastapi.responses import Response
from sqlalchemy import String, delete, func, select
from sqlalchemy.orm import Session

from app.core.config import get_settings
from app.core.database import check_database_connection, get_db
from app.models import (
    EligibilityResult,
    PlacementOpportunity,
    Registration,
    Student,
    StudentInterest,
    StudentPlacement,
    WorkflowRun,
)
from app.repositories.opportunities import OpportunityRepository
from app.schemas.placement import (
    HealthResponse,
    OpportunityResponse,
    StudentResult,
    WorkflowResponse,
)
from app.services.deadline_alert import DeadlineAlertService
from app.services.interest_report import InterestReportService
from app.services.pdf_report import build_placement_report_pdf
from app.services.tokens import InterestTokenService
from app.workflows.email_workflow import PlacementEmailWorkflow

router = APIRouter()
settings = get_settings()


# ── Health ────────────────────────────────────────────────────────────────────

@router.get("/health", response_model=HealthResponse)
def health() -> HealthResponse:
    db_ok = check_database_connection()
    return HealthResponse(
        status="ok" if db_ok else "degraded",
        database="connected" if db_ok else "unavailable",
        dry_run=settings.dry_run,
    )


# ── Opportunities ─────────────────────────────────────────────────────────────

@router.get("/opportunities", response_model=list[OpportunityResponse])
def list_opportunities(
    limit: int = Query(default=100, ge=1, le=500),
    db: Session = Depends(get_db),
):
    return OpportunityRepository(db).list(limit)


@router.get("/opportunities/{opportunity_id}", response_model=OpportunityResponse)
def get_opportunity(opportunity_id: int, db: Session = Depends(get_db)):
    opp = OpportunityRepository(db).get(opportunity_id)
    if opp is None:
        raise HTTPException(status_code=404, detail="Opportunity not found")
    return opp


@router.get("/opportunities/{opportunity_id}/eligibility", response_model=list[StudentResult])
def get_eligibility(opportunity_id: int, db: Session = Depends(get_db)):
    opp = _require_opportunity(opportunity_id, db)
    query = (
        select(EligibilityResult, Student)
        .join(Student, EligibilityResult.student_id == Student.id)
        .where(EligibilityResult.opportunity_id == opportunity_id)
    )
    # When the drive targets a specific batch, exclude ineligible students from
    # other batches — they were never relevant to this drive.
    if opp.required_batch is not None:
        required_batch = str(opp.required_batch).strip().casefold()
        query = query.where(
            (EligibilityResult.eligible == True) |  # noqa: E712
            (func.lower(func.cast(Student.batch, String)) == required_batch)
        )
    rows = db.execute(query).all()
    return [
        StudentResult(
            student_id=result.student_id,
            usn=student.usn,
            name=student.name,
            email=student.email,
            dept=student.dept,
            batch=student.batch,
            cgpa=student.cgpa,
            backlogs=student.backlogs,
            eligible=result.eligible,
            reasons=(result.reason or "").split("; ") if result.reason else [],
        )
        for result, student in rows
    ]


@router.get("/opportunities/{opportunity_id}/statistics")
def opportunity_statistics(opportunity_id: int, db: Session = Depends(get_db)):
    _require_opportunity(opportunity_id, db)
    counts = db.execute(
        select(EligibilityResult.eligible, func.count(EligibilityResult.id))
        .where(EligibilityResult.opportunity_id == opportunity_id)
        .group_by(EligibilityResult.eligible)
    ).all()
    placed_count = db.scalar(
        select(func.count(StudentPlacement.id)).where(
            StudentPlacement.opportunity_id == opportunity_id
        )
    ) or 0
    return {
        "opportunity_id": opportunity_id,
        "eligible": sum(c for e, c in counts if e),
        "ineligible": sum(c for e, c in counts if not e),
        "placed": placed_count,
    }


@router.get("/opportunities/{opportunity_id}/placed")
def get_placed_students(opportunity_id: int, db: Session = Depends(get_db)):
    """List all students marked as placed for a drive."""
    _require_opportunity(opportunity_id, db)
    rows = db.execute(
        select(StudentPlacement, Student)
        .join(Student, StudentPlacement.student_id == Student.id)
        .where(StudentPlacement.opportunity_id == opportunity_id)
    ).all()
    return [
        {
            "student_id": sp.student_id,
            "usn": student.usn,
            "name": student.name,
            "dept": student.dept,
            "batch": student.batch,
            "cgpa": float(student.cgpa) if student.cgpa else None,
        }
        for sp, student in rows
    ]


@router.post("/opportunities/{opportunity_id}/mark-placed")
def mark_students_placed(
    opportunity_id: int,
    body: dict,
    db: Session = Depends(get_db),
):
    """
    Mark one or more eligible students as placed for a drive.
    Body: {"student_ids": [1, 2, 3]}
    Also sets student.is_placed=1, student.placed_company.
    """
    opp = _require_opportunity(opportunity_id, db)
    student_ids: list[int] = body.get("student_ids", [])
    if not student_ids:
        raise HTTPException(status_code=400, detail="No student_ids provided")

    added, skipped = [], []
    for sid in student_ids:
        existing = db.scalar(
            select(StudentPlacement).where(
                StudentPlacement.opportunity_id == opportunity_id,
                StudentPlacement.student_id == sid,
            )
        )
        if existing:
            skipped.append(sid)
        else:
            student = db.get(Student, sid)
            db.add(StudentPlacement(
                opportunity_id=opportunity_id,
                student_id=sid,
                usn=student.usn if student else "",
            ))
            added.append(sid)

        # Sync placement status onto the student row itself
        student = db.get(Student, sid)
        if student:
            student.is_placed = 1
            student.placed_company = opp.company_name

    db.commit()
    return {"added": len(added), "skipped": len(skipped), "student_ids_added": added}


@router.delete("/opportunities/{opportunity_id}/mark-placed/{student_id}")
def unmark_student_placed(
    opportunity_id: int,
    student_id: int,
    db: Session = Depends(get_db),
):
    """Remove a placed marking for a student from a specific drive."""
    _require_opportunity(opportunity_id, db)
    record = db.scalar(
        select(StudentPlacement).where(
            StudentPlacement.opportunity_id == opportunity_id,
            StudentPlacement.student_id == student_id,
        )
    )
    if record is None:
        raise HTTPException(status_code=404, detail="Placement record not found")
    db.delete(record)

    # Clear student.is_placed only if no other drive has them placed
    other = db.scalar(
        select(StudentPlacement).where(
            StudentPlacement.student_id == student_id,
            StudentPlacement.opportunity_id != opportunity_id,
        )
    )
    if not other:
        student = db.get(Student, student_id)
        if student:
            student.is_placed = 0
            student.placed_company = None
            student.placed_ctc = None

    db.commit()
    return {"removed": True}


@router.post("/students/mark-placed")
def mark_students_placed_global(body: dict, db: Session = Depends(get_db)):
    """
    Mark students as placed directly from the Configuration panel (no specific drive).
    Body: {"usns": ["USN1","USN2"], "company": "...", "ctc": "..."}
    Sets student.is_placed=1, placed_company, placed_ctc.
    Also inserts a student_placement record for the matching drive (if found),
    so the placement shows up in the drive modal's Placed tab.
    """
    usns: list[str] = body.get("usns", [])
    company: str = body.get("company", "") or ""
    ctc: str = body.get("ctc", "") or ""
    if not usns:
        raise HTTPException(status_code=400, detail="No USNs provided")

    # Find the most recent drive matching the company name (case-insensitive)
    matching_opp = None
    if company:
        matching_opp = db.scalar(
            select(PlacementOpportunity)
            .where(func.lower(PlacementOpportunity.company_name) == company.strip().lower())
            .order_by(PlacementOpportunity.id.desc())
        )

    updated = 0
    for usn in usns:
        student = db.scalar(select(Student).where(Student.usn == usn))
        if student:
            student.is_placed = 1
            if company:
                student.placed_company = company
            if ctc:
                student.placed_ctc = ctc

            # Sync to student_placement so the drive modal reflects it
            if matching_opp:
                existing = db.scalar(
                    select(StudentPlacement).where(
                        StudentPlacement.opportunity_id == matching_opp.id,
                        StudentPlacement.student_id == student.id,
                    )
                )
                if existing:
                    if ctc:
                        existing.ctc = ctc
                else:
                    db.add(StudentPlacement(
                        opportunity_id=matching_opp.id,
                        student_id=student.id,
                        ctc=ctc or None,
                    ))

            updated += 1

    db.commit()
    return {"updated": updated}


@router.post("/students/unmark-placed")
def unmark_students_placed_global(body: dict, db: Session = Depends(get_db)):
    """
    Remove placed status from students in the Configuration panel.
    Body: {"usns": ["USN1","USN2"]}
    Also removes the matching student_placement record so the drive modal stays in sync.
    """
    usns: list[str] = body.get("usns", [])
    if not usns:
        raise HTTPException(status_code=400, detail="No USNs provided")

    updated = 0
    for usn in usns:
        student = db.scalar(select(Student).where(Student.usn == usn))
        if student:
            # Remove student_placement records for the company this student was placed at
            if student.placed_company:
                opp = db.scalar(
                    select(PlacementOpportunity)
                    .where(func.lower(PlacementOpportunity.company_name) == student.placed_company.strip().lower())
                    .order_by(PlacementOpportunity.id.desc())
                )
                if opp:
                    db.execute(
                        delete(StudentPlacement).where(
                            StudentPlacement.opportunity_id == opp.id,
                            StudentPlacement.student_id == student.id,
                        )
                    )

            student.is_placed = 0
            student.placed_company = None
            student.placed_ctc = None
            updated += 1

    db.commit()
    return {"updated": updated}


@router.get("/opportunities/{opportunity_id}/export-placed")
def download_placed_excel(opportunity_id: int, db: Session = Depends(get_db)):
    """
    Download the official placed-students Excel with embedded student photos.
    Format: SL NO | STUDENT NAME | USN | NAME OF THE COMPANY PLACED | CTC | PHOTO
    Photos are loaded from the photos/ folder by USN filename.
    """
    opp = _require_opportunity(opportunity_id, db)
    rows = db.execute(
        select(StudentPlacement, Student)
        .join(Student, StudentPlacement.student_id == Student.id)
        .where(StudentPlacement.opportunity_id == opportunity_id)
        .order_by(StudentPlacement.placed_at)
    ).all()

    if not rows:
        raise HTTPException(status_code=404, detail="No placed students for this opportunity")

    students_data = [
        {
            "sl": idx,
            "name": student.name or "",
            "usn": student.usn or "",
            "company": opp.company_name,
            "ctc": sp.ctc or opp.salary_package or "",
        }
        for idx, (sp, student) in enumerate(rows, 1)
    ]

    from app.services.placed_export import build_placed_excel
    import os
    photos_dir = os.path.join(
        os.path.dirname(os.path.dirname(os.path.dirname(__file__))), "photos"
    )

    batch_year = rows[0][1].batch if rows else ""
    sheet_title = f"{batch_year} Graduating Batch" if batch_year else opp.company_name

    excel_bytes = build_placed_excel(
        students=students_data,
        sheet_title=sheet_title,
        photos_dir=photos_dir,
    )

    safe = "".join(c if c.isalnum() or c in "-_" else "_" for c in opp.company_name)
    filename = f"Placed_{safe}_{opp.id}.xlsx"
    return Response(
        content=excel_bytes,
        media_type="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        headers={"Content-Disposition": f'attachment; filename="{filename}"'},
    )


# ── Placed students — global export (all drives, all placed students) ─────────

@router.get("/export-placed-all")
def download_all_placed_excel(db: Session = Depends(get_db)):
    """
    Download a combined placed-students Excel covering ALL drives.
    Each row: SL NO | STUDENT NAME | USN | COMPANY | CTC | PHOTO
    """
    rows = db.execute(
        select(StudentPlacement, Student, PlacementOpportunity)
        .join(Student, StudentPlacement.student_id == Student.id)
        .join(PlacementOpportunity, StudentPlacement.opportunity_id == PlacementOpportunity.id)
        .order_by(StudentPlacement.placed_at)
    ).all()

    if not rows:
        raise HTTPException(status_code=404, detail="No placed students found")

    students_data = [
        {
            "sl": idx,
            "name": student.name or "",
            "usn": student.usn or "",
            "company": opp.company_name,
            "ctc": sp.ctc or opp.salary_package or "",
        }
        for idx, (sp, student, opp) in enumerate(rows, 1)
    ]

    from app.services.placed_export import build_placed_excel
    import os
    photos_dir = os.path.join(
        os.path.dirname(os.path.dirname(os.path.dirname(__file__))), "photos"
    )

    excel_bytes = build_placed_excel(
        students=students_data,
        sheet_title="All Placed Students",
        photos_dir=photos_dir,
    )

    return Response(
        content=excel_bytes,
        media_type="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        headers={"Content-Disposition": 'attachment; filename="Placed_All_Students.xlsx"'},
    )


@router.get("/opportunities/{opportunity_id}/interest-summary")
def interest_summary(opportunity_id: int, db: Session = Depends(get_db)):
    """Counts of student interest responses for an optional drive."""
    _require_opportunity(opportunity_id, db)
    rows = db.execute(
        select(StudentInterest.status, func.count(StudentInterest.id))
        .where(StudentInterest.opportunity_id == opportunity_id)
        .group_by(StudentInterest.status)
    ).all()
    summary = {status: count for status, count in rows}
    registered = db.scalar(
        select(func.count(Registration.id)).where(Registration.opportunity_id == opportunity_id)
    ) or 0
    return {
        "opportunity_id": opportunity_id,
        "interested": summary.get("INTERESTED", 0),
        "not_interested": summary.get("NOT_INTERESTED", 0),
        "no_response": summary.get("NO_RESPONSE", 0),
        "registered": registered,
    }


@router.get("/opportunities/{opportunity_id}/export-excel")
def download_interest_excel(opportunity_id: int, db: Session = Depends(get_db)):
    """Download an Excel file of students who clicked YES for an optional drive."""
    _require_opportunity(opportunity_id, db)
    try:
        filename, workbook_bytes = InterestReportService(db).build_excel_bytes(opportunity_id)
    except ValueError as exc:
        raise HTTPException(status_code=404, detail=str(exc))
    return Response(
        content=workbook_bytes,
        media_type="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        headers={"Content-Disposition": f'attachment; filename="{filename}"'},
    )


@router.post("/opportunities/{opportunity_id}/export-eligible")
def send_eligible_report(opportunity_id: int, db: Session = Depends(get_db)):
    """Build the eligible-student Excel (Name, USN, CGPA, 10th%, 12th%, Resume) and email to PO."""
    _require_opportunity(opportunity_id, db)
    try:
        result = InterestReportService(db).send_eligible_students(opportunity_id)
        return result
    except ValueError as exc:
        raise HTTPException(status_code=404, detail=str(exc))


@router.post("/opportunities/{opportunity_id}/notify-eligible")
def notify_eligible_students(opportunity_id: int, db: Session = Depends(get_db)):
    """Send eligibility notification emails to all eligible students for a drive.

    Useful when the original workflow got stuck or the opportunity was reprocessed
    and the per-student eligibility emails need to be (re-)sent.
    """
    _require_opportunity(opportunity_id, db)
    try:
        return PlacementEmailWorkflow(db).notify_eligible_students(opportunity_id)
    except ValueError as exc:
        raise HTTPException(status_code=404, detail=str(exc))


@router.post("/opportunities/{opportunity_id}/export-interest")
def send_interest_report(opportunity_id: int, db: Session = Depends(get_db)):
    """Build the interested-student Excel and email it to the coordinator."""
    _require_opportunity(opportunity_id, db)
    try:
        result = InterestReportService(db).build_and_send(opportunity_id)
        result.pop("workbook_bytes", None)  # not JSON-serialisable
        return result
    except ValueError as exc:
        raise HTTPException(status_code=404, detail=str(exc))


@router.get("/opportunities/{opportunity_id}/report.pdf")
def download_pdf_report(opportunity_id: int, db: Session = Depends(get_db)):
    """Download a PDF summary of the placement drive and eligible students."""
    opp = _require_opportunity(opportunity_id, db)
    from app.models import EligibilityResult as ER

    rows = db.execute(
        select(ER, Student)
        .join(Student, ER.student_id == Student.id)
        .where(ER.opportunity_id == opportunity_id, ER.eligible == True)  # noqa: E712
    ).all()
    eligible = [
        StudentResult(
            student_id=er.student_id,
            usn=student.usn,
            name=student.name,
            email=student.email,
            dept=student.dept,
            batch=student.batch,
            cgpa=student.cgpa,
            backlogs=student.backlogs,
            eligible=True,
            reasons=[],
        )
        for er, student in rows
    ]
    pdf_bytes = build_placement_report_pdf(opp, eligible)
    safe = "".join(c if c.isalnum() or c in "-_" else "_" for c in opp.company_name)
    return Response(
        content=pdf_bytes,
        media_type="application/pdf",
        headers={"Content-Disposition": f'attachment; filename="Report_{safe}_{opp.id}.pdf"'},
    )


# ── Email polling ─────────────────────────────────────────────────────────────

@router.post("/emails/poll")
def poll_unread_emails(db: Session = Depends(get_db)):
    """Manually trigger the same idempotent poll used by the hourly scheduler."""
    try:
        return {"processed": PlacementEmailWorkflow(db).run_unread()}
    except Exception as exc:
        db.rollback()
        raise HTTPException(status_code=500, detail=f"Inbox poll failed: {type(exc).__name__}: {exc}") from exc


# ── Student interest response ─────────────────────────────────────────────────

@router.post("/interest/{token}/{response}")
@router.get("/interest/{token}/{response}")
def record_interest(token: str, response: str, db: Session = Depends(get_db)):
    """
    Called when a student clicks YES or NO in their notification email.
    On YES: creates a Registration row and triggers an interest report email to coordinator.
    """
    if response not in {"yes", "no"}:
        raise HTTPException(status_code=400, detail="Response must be 'yes' or 'no'")

    token_service = InterestTokenService()
    claims = token_service.verify(token)
    if claims is None:
        raise HTTPException(status_code=401, detail="Invalid or expired token")

    opp = OpportunityRepository(db).get(claims["opportunity_id"])
    if opp is None:
        raise HTTPException(status_code=404, detail="Opportunity not found")

    if opp.registration_deadline:
        deadline_naive = opp.registration_deadline
        if deadline_naive.tzinfo is None:
            # DB stores naive UTC
            from datetime import timezone
            deadline_aware = deadline_naive.replace(tzinfo=timezone.utc)
        else:
            deadline_aware = deadline_naive
        if deadline_aware <= datetime.now(UTC):
            raise HTTPException(status_code=410, detail="Registration deadline has passed")

    interest = db.scalar(
        select(StudentInterest).where(
            StudentInterest.opportunity_id == claims["opportunity_id"],
            StudentInterest.student_id == claims["student_id"],
        )
    )
    if interest is None or not _hmac_compare(token_service.hash(token), interest.response_token_hash):
        raise HTTPException(status_code=401, detail="Token is not valid for this student")

    interest.status = "INTERESTED" if response == "yes" else "NOT_INTERESTED"
    interest.responded_at = datetime.now(UTC).replace(tzinfo=None)

    if response == "yes":
        registration = db.scalar(
            select(Registration).where(
                Registration.opportunity_id == claims["opportunity_id"],
                Registration.student_id == claims["student_id"],
            )
        )
        if registration is None:
            db.add(Registration(
                opportunity_id=claims["opportunity_id"],
                student_id=claims["student_id"],
                interest_status="INTERESTED",
                registration_timestamp=datetime.now(UTC).replace(tzinfo=None),
            ))
        db.commit()

        # Append student to persistent Excel and email updated file to coordinator
        try:
            InterestReportService(db).on_student_yes(
                claims["opportunity_id"],
                claims["student_id"],
            )
        except Exception as exc:
            import logging
            logging.getLogger(__name__).warning(
                "Interest Excel update failed for opp %d student %d: %s",
                claims["opportunity_id"], claims["student_id"], exc
            )
    else:
        db.commit()

    student = db.get(Student, claims["student_id"])
    name = student.name if student else "Student"
    if response == "yes":
        return _html_page(
            "✅ Interest Recorded!",
            f"Thank you <strong>{name}</strong>!<br><br>"
            f"Your interest in <strong>{opp.company_name} — {opp.job_role}</strong> has been recorded.<br><br>"
            f"The placement cell will be in touch before the deadline.",
            "green"
        )
    else:
        return _html_page(
            "📝 Response Recorded",
            "Your response has been recorded. Thank you.",
            "gray"
        )


def _html_page(title: str, message: str, color: str = "green"):
    from fastapi.responses import HTMLResponse
    colors = {"green": "#22c55e", "orange": "#f59e0b", "gray": "#8b93a8"}
    c = colors.get(color, "#22c55e")
    icon = title.split()[0]
    heading = " ".join(title.split()[1:])
    inbox = get_settings().gmail_account
    html = f"""<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{heading}</title>
<style>
*{{box-sizing:border-box;margin:0;padding:0}}
body{{font-family:'Segoe UI',system-ui,sans-serif;background:#0f1117;color:#e2e8f0;
  display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px}}
.card{{background:#181c27;border:1px solid #2a2f42;border-radius:14px;padding:40px 36px;
  max-width:460px;width:100%;text-align:center;box-shadow:0 8px 32px rgba(0,0,0,.5)}}
.icon{{font-size:3.5rem;margin-bottom:14px}}
h1{{font-size:1.4rem;font-weight:700;color:{c};margin-bottom:14px}}
p{{font-size:.95rem;color:#8b93a8;line-height:1.8}}
.brand{{margin-top:28px;font-size:.72rem;color:#4a5268;border-top:1px solid #2a2f42;padding-top:14px}}
</style>
</head>
<body>
<div class="card">
  <div class="icon">{icon}</div>
  <h1>{heading}</h1>
  <p>{message}</p>
  <div class="brand">Placement AI System &mdash; {inbox}</div>
</div>
</body>
</html>"""
    return HTMLResponse(content=html)


# ── Deadline alerts ───────────────────────────────────────────────────────────

@router.post("/alerts/check")
def trigger_deadline_check(db: Session = Depends(get_db)):
    """Manually trigger a deadline alert check (same as the background scheduler)."""
    fired = DeadlineAlertService(db).run()
    return {"alerts_fired": len(fired), "details": fired}


# ── Workflows ─────────────────────────────────────────────────────────────────

@router.get("/workflows/{workflow_id}", response_model=WorkflowResponse)
def get_workflow(workflow_id: int, db: Session = Depends(get_db)):
    workflow = db.get(WorkflowRun, workflow_id)
    if workflow is None:
        raise HTTPException(status_code=404, detail="Workflow not found")
    return workflow


# ── Helpers ───────────────────────────────────────────────────────────────────

def _require_opportunity(opportunity_id: int, db: Session) -> PlacementOpportunity:
    opp = OpportunityRepository(db).get(opportunity_id)
    if opp is None:
        raise HTTPException(status_code=404, detail="Opportunity not found")
    return opp


def _hmac_compare(left: str, right: str | None) -> bool:
    return right is not None and _hmac.compare_digest(left, right)
