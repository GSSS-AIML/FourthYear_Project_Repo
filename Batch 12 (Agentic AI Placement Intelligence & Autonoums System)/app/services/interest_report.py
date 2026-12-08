"""
Interest Report Service
───────────────────────
Maintains a persistent Excel file per opportunity.

When a student clicks YES:
  1. Their row is appended to the Excel (or file is created if first YES)
  2. Updated Excel is emailed to coordinator

The file is stored at:  exports/interested_<company>_<opp_id>.xlsx

Coordinator always receives the LATEST version with ALL interested students.
"""

from __future__ import annotations

import logging
from datetime import UTC, datetime
from io import BytesIO
from pathlib import Path

from openpyxl import Workbook, load_workbook
from openpyxl.styles import Alignment, Font, PatternFill
from sqlalchemy import select
from sqlalchemy.orm import Session

from app.core.config import get_settings
from app.models import PlacementOpportunity, Registration, Student, StudentInterest
from app.services.gmail_test import GmailTestAdapter

logger = logging.getLogger(__name__)

# Default columns per spec: Name, USN, CGPA, 10th %, 12th %, Resume Link
COLUMNS = [
    ("S.No",        None),
    ("Name",        "name"),
    ("USN",         "usn"),
    ("CGPA",        "cgpa"),
    ("10th %",      "tenth_percentage"),
    ("12th %",      "twelfth_percentage"),
    ("Resume Link", "resume"),
]


class InterestReportService:

    def __init__(self, db: Session) -> None:
        self.db = db
        self.settings = get_settings()
        export_dir = Path(self.settings.export_directory)
        export_dir.mkdir(parents=True, exist_ok=True)
        self._export_dir = export_dir

    # ── Public API ────────────────────────────────────────────

    def on_student_yes(self, opportunity_id: int, student_id: int) -> None:
        """
        Called when a student clicks YES.
        Only records the interest in the persistent Excel file.
        The email to PO is sent at T-30min by the deadline scheduler (F9),
        NOT on every click — unless manually triggered via API.
        """
        opp = self.db.get(PlacementOpportunity, opportunity_id)
        student = self.db.get(Student, student_id)
        if opp is None or student is None:
            return

        filepath = self._filepath(opp)
        self._append_student(filepath, opp, student)

        logger.info(
            "Interest recorded: %s added to %s (email will be sent at T-30min)",
            student.name, filepath.name
        )
        # ── Do NOT email the coordinator here ──
        # Email is sent automatically at T-30min before deadline by DeadlineAlertService.
        # To send manually, use POST /api/opportunities/{id}/export-interest

    def build_and_send(self, opportunity_id: int) -> dict:
        """
        Rebuild Excel from ALL current YES students and send to coordinator.
        Used by the manual /export-interest API endpoint.
        """
        opp = self.db.get(PlacementOpportunity, opportunity_id)
        if opp is None:
            raise ValueError(f"Opportunity {opportunity_id} not found")

        students = self._interested_students(opportunity_id)
        filepath = self._filepath(opp)
        self._rebuild_excel(filepath, opp, students)

        sent = False
        if not self.settings.dry_run and students:
            sent = self._send_to_coordinator(opp, filepath)
        else:
            logger.info(
                "[dry_run] Would send interest report (%d students) for opp %d",
                len(students), opportunity_id
            )
            sent = self.settings.dry_run

        return {
            "opportunity_id": opportunity_id,
            "company": opp.company_name,
            "role": opp.job_role,
            "interested_count": len(students),
            "filename": filepath.name,
            "sent_to": self.settings.coordinator_email if sent else None,
            "dry_run": self.settings.dry_run,
            "workbook_bytes": filepath.read_bytes() if filepath.exists() else b"",
        }

    def build_excel_bytes(self, opportunity_id: int) -> tuple[str, bytes]:
        """Return (filename, bytes) for the download endpoint."""
        opp = self.db.get(PlacementOpportunity, opportunity_id)
        if opp is None:
            raise ValueError(f"Opportunity {opportunity_id} not found")
        students = self._interested_students(opportunity_id)
        filepath = self._filepath(opp)
        self._rebuild_excel(filepath, opp, students)
        return filepath.name, filepath.read_bytes()

    # ── Excel file helpers ────────────────────────────────────

    def _filepath(self, opp: PlacementOpportunity) -> Path:
        safe = "".join(c if c.isalnum() or c in "-_" else "_" for c in opp.company_name)
        return self._export_dir / f"Interested_{safe}_{opp.id}.xlsx"

    def _append_student(self, filepath: Path, opp: PlacementOpportunity, student: Student) -> None:
        """Add one student row. If company template exists, rebuild from scratch (simpler + correct)."""
        template_bytes, _ = self._get_template(opp)
        if template_bytes:
            # For company template format, collect all current YES students and rebuild
            students = self._interested_students(opp.id)
            # Make sure this student is included (may not be committed yet)
            if not any(s.id == student.id for s in students):
                students.append(student)
            self._rebuild_excel(filepath, opp, students)
            return

        # Default format — append row
        if filepath.exists():
            wb = load_workbook(filepath)
            ws = wb.active
            for row in ws.iter_rows(min_row=5, values_only=True):
                if row and str(row[2]) == str(student.usn):
                    logger.debug("Student %s already in Excel — skipping", student.usn)
                    return
            next_row = ws.max_row + 1
            serial = next_row - 4
        else:
            wb, ws = self._create_workbook(opp)
            next_row = 5
            serial = 1

        alt_fill = PatternFill("solid", fgColor="EBF3FB")
        fill = alt_fill if serial % 2 == 0 else None
        row_data = self._student_row(serial, student)
        for col, value in enumerate(row_data, 1):
            cell = ws.cell(next_row, col, value)
            if fill:
                cell.fill = fill
        wb.save(filepath)

    def _get_template(self, opp: PlacementOpportunity) -> tuple[bytes | None, str]:
        """Return (template_bytes, template_name) from the saved company Excel, or (None, default)."""
        if opp.company_excel_template:
            path = Path(opp.company_excel_template)
            if path.exists():
                return path.read_bytes(), path.name
        return None, "eligible_students.xlsx"

    def _rebuild_excel(self, filepath: Path, opp: PlacementOpportunity, students: list[Student]) -> None:
        """Rebuild from scratch — use company template if available, else default columns."""
        template_bytes, template_name = self._get_template(opp)

        if template_bytes:
            # Fill company's own Excel format using RegistrationExcelExporter
            from app.services.excel_export import RegistrationExcelExporter
            _, workbook_bytes = RegistrationExcelExporter().build(students, template_bytes, template_name)
            filepath.write_bytes(workbook_bytes)
            logger.info("Built Excel using company template: %s (%d students)", template_name, len(students))
        else:
            # Default: our formatted workbook with spec columns
            wb, ws = self._create_workbook(opp)
            alt_fill = PatternFill("solid", fgColor="EBF3FB")
            for idx, student in enumerate(students, 1):
                row_data = self._student_row(idx, student)
                for col, value in enumerate(row_data, 1):
                    cell = ws.cell(idx + 4, col, value)
                    if idx % 2 == 0:
                        cell.fill = alt_fill
            wb.save(filepath)

    def _create_workbook(self, opp: PlacementOpportunity):
        """Create a new workbook with title + header rows."""
        wb = Workbook()
        ws = wb.active
        ws.title = "Interested Students"

        # Row 1 — title
        ws.merge_cells("A1:G1")
        ws["A1"] = f"Eligible Students — {opp.company_name}" + (f" | {opp.job_role}" if opp.job_role else "")
        ws["A1"].font = Font(bold=True, size=13)
        ws["A1"].alignment = Alignment(horizontal="center")

        # Row 2 — subtitle
        ws.merge_cells("A2:G2")
        from app.services.deadline_parser import fmt_ist
        deadline_str = fmt_ist(opp.registration_deadline, "%d %B %Y %I:%M %p IST") if opp.registration_deadline else "No deadline set"
        ws["A2"] = (
            f"Deadline: {deadline_str}  |  "
            f"Classification: {opp.mandatory_status}  |  "
            f"Generated: {datetime.now(UTC).strftime('%d %b %Y %H:%M UTC')}"
        )
        ws["A2"].alignment = Alignment(horizontal="center")

        # Row 3 — blank spacer
        # Row 4 — headers
        header_fill = PatternFill("solid", fgColor="1F4E79")
        header_font = Font(bold=True, color="FFFFFF")
        for col, (header, _) in enumerate(COLUMNS, 1):
            cell = ws.cell(4, col, header)
            cell.fill = header_fill
            cell.font = header_font
            cell.alignment = Alignment(horizontal="center")

        # Column widths
        from openpyxl.utils import get_column_letter
        widths = [6, 28, 14, 8, 8, 8, 50]
        for col, width in enumerate(widths, 1):
            ws.column_dimensions[get_column_letter(col)].width = width

        return wb, ws

    @staticmethod
    def _student_row(serial: int, student: Student) -> list:
        def to_float(v):
            try:
                return float(v) if v not in (None, "") else ""
            except (ValueError, TypeError):
                return ""
        return [
            serial,
            student.name or "",
            student.usn or "",
            float(student.cgpa) if student.cgpa else "",
            to_float(student.tenth_percentage),
            to_float(student.twelfth_percentage),
            student.resume or "",
        ]

    # ── Email helpers ─────────────────────────────────────────

    def send_eligible_students(self, opportunity_id: int) -> dict:
        """Build Excel of ALL eligible students for a drive and email to PO."""
        from sqlalchemy import select as sa_select
        from app.models import EligibilityResult

        opp = self.db.get(PlacementOpportunity, opportunity_id)
        if opp is None:
            raise ValueError(f"Opportunity {opportunity_id} not found")

        students = list(self.db.execute(
            sa_select(Student)
            .join(EligibilityResult, EligibilityResult.student_id == Student.id)
            .where(
                EligibilityResult.opportunity_id == opportunity_id,
                EligibilityResult.eligible == True,  # noqa: E712
            )
            .order_by(Student.name)
        ).scalars().all())

        filepath = self._export_dir / f"Eligible_{opp.company_name.replace(' ', '_')}_{opp.id}.xlsx"
        self._rebuild_excel(filepath, opp, students)

        sent = False
        if not self.settings.dry_run:
            sent = self._send_to_coordinator(opp, filepath, label="Eligible")
        else:
            logger.info("[dry_run] Would send eligible students Excel for opp %d", opportunity_id)
            sent = True

        return {
            "opportunity_id": opportunity_id,
            "company": opp.company_name,
            "role": opp.job_role,
            "eligible_count": len(students),
            "filename": filepath.name,
            "sent_to": self.settings.coordinator_email if sent else None,
            "dry_run": self.settings.dry_run,
        }

    def _send_to_coordinator(self, opp: PlacementOpportunity, filepath: Path, label: str = "Interested") -> bool:
        file_bytes = filepath.read_bytes()
        # count actual data rows
        try:
            wb = load_workbook(BytesIO(file_bytes), read_only=True, data_only=True)
            ws = wb.active
            row_count = sum(1 for row in ws.iter_rows(min_row=5, values_only=True) if any(row))
        except Exception:
            row_count = "?"

        subject = (
            f"[Placement] {label}  "
            f"{opp.company_name}" + (f" / {opp.job_role}" if opp.job_role else "") 
        )
        html_body = self._email_body(opp, row_count)
        plain_body = (
            f"Dear Co-Ordinator,\n\n"
            f"Company : {opp.company_name}\n"
            + (f"Role    : {opp.job_role}\n" if opp.job_role else "")
            + f"Package : {opp.salary_package or 'Not specified'}\n"
            f"Students: {row_count}\n\n"
            f"The attached Excel contains the complete list.\n\n"
            f"— Placement AI System\n  {self.settings.gmail_account}"
        )

        try:
            GmailTestAdapter().send_message(
                self.settings.coordinator_email,
                subject,
                plain_body,
                attachments=[(
                    filepath.name,
                    file_bytes,
                    "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
                )],
                html_body=html_body,
            )
            logger.info(
                "Interest Excel emailed to %s (%s)",
                self.settings.coordinator_email, filepath.name
            )
            return True
        except Exception as exc:
            logger.error("Failed to email interest report: %s", exc)
            return False

    @staticmethod
    def _email_body(opp: PlacementOpportunity, count) -> str:
        from app.services.deadline_parser import fmt_ist
        deadline_str = fmt_ist(opp.registration_deadline)
        role_row = f'<tr><td class="label">Role</td><td class="value">{opp.job_role}</td></tr>' if opp.job_role else ""
        return f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<style>
  body {{ font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1a1a2e; }}
  .card {{ background: #ffffff; border-radius: 10px; max-width: 600px; margin: 0 auto; box-shadow: 0 2px 12px rgba(0,0,0,0.10); overflow: hidden; }}
  .header {{ background: linear-gradient(135deg, #1F4E79 0%, #2e86de 100%); padding: 28px 32px; color: #fff; }}
  .header h1 {{ margin: 0 0 6px; font-size: 20px; font-weight: 700; letter-spacing: 0.3px; }}
  .header p {{ margin: 0; font-size: 13px; opacity: 0.85; }}
  .badge {{ display: inline-block; background: rgba(255,255,255,0.2); border-radius: 20px; padding: 3px 12px; font-size: 12px; margin-top: 10px; }}
  .body {{ padding: 28px 32px; }}
  .body p {{ margin: 0 0 16px; font-size: 14px; line-height: 1.6; color: #444; }}
  table.info {{ width: 100%; border-collapse: collapse; margin: 16px 0 24px; }}
  table.info td {{ padding: 9px 12px; font-size: 14px; border-bottom: 1px solid #eef0f4; }}
  table.info td.label {{ color: #6b7280; font-weight: 600; width: 36%; white-space: nowrap; }}
  table.info td.value {{ color: #1a1a2e; font-weight: 500; }}
  .count-box {{ background: #eef6ff; border-left: 4px solid #2e86de; border-radius: 6px; padding: 14px 18px; margin: 0 0 24px; font-size: 14px; color: #1F4E79; font-weight: 600; }}
  .footer {{ background: #f8fafc; border-top: 1px solid #eef0f4; padding: 16px 32px; font-size: 12px; color: #9ca3af; text-align: center; }}
</style>
</head>
<body>
<div class="card">
  <div class="header">
    <h1>📊 Placement Interest Report</h1>
    <p>Student interest summary for the drive below</p>
    <span class="badge">Placement AI System</span>
  </div>
  <div class="body">
    <p>Dear Co-Ordinator,</p>
    <p>The following placement drive has received student interest responses. The complete Excel report is attached for your review.</p>
    <table class="info">
      <tr><td class="label">Company</td><td class="value">{opp.company_name}</td></tr>
      {role_row}
      <tr><td class="label">Package</td><td class="value">{opp.salary_package or 'Not specified'}</td></tr>
      <tr><td class="label">Deadline</td><td class="value">{deadline_str}</td></tr>
    </table>
    <div class="count-box">🎓 Total Interested Students: {count}</div>
    <p>The attached Excel file contains the complete, up-to-date list of all interested students.</p>
  </div>
  <div class="footer">
    Sent automatically by the Placement AI System &mdash; {get_settings().gmail_account}
  </div>
</div>
</body>
</html>"""

    def _interested_students(self, opportunity_id: int) -> list[Student]:
        return list(self.db.execute(
            select(Student)
            .join(StudentInterest, StudentInterest.student_id == Student.id)
            .where(
                StudentInterest.opportunity_id == opportunity_id,
                StudentInterest.status == "INTERESTED",
            )
            .order_by(Student.name)
        ).scalars().all())
