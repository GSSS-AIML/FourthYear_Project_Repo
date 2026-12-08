"""
PlacementEmailWorkflow
──────────────────────
Top-level orchestrator that ties every service together for a single inbox poll.

Flow (matches the whiteboard diagram):
  1. Poll Gmail inbox for unread emails from the Placement Officer (PO)
  2. Validate sender via EmailMonitoringAgent
  3. Extract attachment text + Excel template
  4. Analyse email → classify MANDATORY / OPTIONAL → store PlacementOpportunity
  5. Evaluate eligibility against all students
  6. Build outputs (Excel + PDF report)
  7. Deliver:
       MANDATORY → forward original email to Google Group
                   send report + Excel to coordinator only
                   send plain notice to each eligible student
       OPTIONAL  → send report to coordinator only
                   send personalised YES/NO interest link to each eligible student
  8. Mark email as seen
  9. Mark WorkflowRun COMPLETED (or FAILED on error)
"""

from __future__ import annotations

import logging
import re
from pathlib import Path

from sqlalchemy import select
from sqlalchemy.orm import Session

from app.agents.email_agent import EmailMonitoringAgent, PlacementEmail
from app.core.config import get_settings
from app.models import PlacementOpportunity, Student, StudentInterest, EligibilityResult
from app.schemas.placement import ProcessEmailRequest
from app.services.attachments import AttachmentTextExtractor
from app.services.excel_export import RegistrationExcelExporter
from app.services.gmail_test import GmailTestAdapter
from app.services.interest_report import InterestReportService
from app.services.pdf_report import build_placement_report_pdf
from app.services.tokens import InterestTokenService
from app.services.workflow import PlacementWorkflowOrchestrator

logger = logging.getLogger(__name__)


class PlacementEmailWorkflow:
    """Runs the full placement pipeline from unread email to reports and tracking."""

    def __init__(self, db: Session):
        self.db = db
        self.settings = get_settings()
        self._monitor = EmailMonitoringAgent(self.settings.po_email)

    # ------------------------------------------------------------------
    # Entry points
    # ------------------------------------------------------------------

    def run_unread(self, account: str | None = None) -> list[dict]:
        """Process all unread emails from the PO inbox, skipping already-processed Message-IDs."""
        from sqlalchemy import select as sa_select
        messages = GmailTestAdapter().unread_hod_messages(account=account)
        results = []
        for message in messages:
            # ── Dedup: skip if this Message-ID was already processed ──────
            if message.message_id:
                existing = self.db.scalar(
                    sa_select(PlacementOpportunity).where(
                        PlacementOpportunity.email_message_id == message.message_id
                    )
                )
                if existing:
                    logger.info(
                        "Skipping duplicate Message-ID %s (already opp id=%d)",
                        message.message_id, existing.id,
                    )
                    GmailTestAdapter().mark_seen(message.message_id, account=account)
                    continue

            # ── Sender validation ─────────────────────────────────────────
            envelope = PlacementEmail(
                message_id=message.message_id,
                sender=message.sender,
                recipient=message.recipient,
                subject=message.subject,
                body=message.body,
            )
            if not self._monitor.accept(envelope):
                logger.warning(
                    "Rejected email from unexpected sender: %s (expected %s)",
                    message.sender, self.settings.po_email,
                )
                continue
            try:
                results.append(self._process_message(message, account=account))
            except Exception as exc:
                logger.error("Error processing message %s: %s", message.message_id, exc, exc_info=True)
                results.append({"message_id": message.message_id, "error": str(exc)})
        return results

    def run_latest(self) -> dict:
        """Process only the most recent unread PO email (used by /emails/poll-latest)."""
        messages = GmailTestAdapter().unread_hod_messages(limit=1)
        if not messages:
            raise LookupError("No unread PO email found in the placement inbox")
        return self._process_message(messages[0])

    # ------------------------------------------------------------------
    # Re-send eligibility notifications (for stuck / reprocessed opportunities)
    # ------------------------------------------------------------------

    def notify_eligible_students(self, opportunity_id: int) -> dict:
        """
        Send eligibility notification emails to all eligible students for an
        existing opportunity.  Used when the original workflow got stuck or the
        opportunity was reprocessed and notifications need to be re-sent.
        """
        import time

        opp = self.db.get(PlacementOpportunity, opportunity_id)
        if opp is None:
            raise ValueError(f"Opportunity {opportunity_id} not found")

        # Load eligible students from stored EligibilityResult rows
        eligible_rows = self.db.execute(
            select(EligibilityResult).where(
                EligibilityResult.opportunity_id == opportunity_id,
                EligibilityResult.eligible == True,  # noqa: E712
            )
        ).scalars().all()

        if not eligible_rows:
            return {
                "opportunity_id": opportunity_id,
                "company": opp.company_name,
                "mandatory_status": opp.mandatory_status,
                "eligible_count": 0,
                "notified": 0,
                "skipped": 0,
                "message": "No eligible students found — re-evaluate eligibility first.",
            }

        student_ids = [r.student_id for r in eligible_rows]
        students = list(self.db.scalars(
            select(Student).where(Student.id.in_(student_ids)).order_by(Student.name)
        ))

        if self.settings.dry_run:
            logger.info("[dry_run] Would notify %d eligible students for opp %d", len(students), opportunity_id)
            return {
                "opportunity_id": opportunity_id,
                "company": opp.company_name,
                "mandatory_status": opp.mandatory_status,
                "eligible_count": len(students),
                "notified": len(students),
                "skipped": 0,
                "dry_run": True,
            }

        adapter = GmailTestAdapter()
        notified = 0
        skipped = 0

        for student in students:
            if not student.email:
                skipped += 1
                continue
            try:
                if opp.mandatory_status == "MANDATORY":
                    plain = self._student_notice(opp, student, token=None)
                    html  = self._student_notice_mandatory_html(opp, student)
                    adapter.send_message(
                        student.email,
                        f"[Placement] {opp.company_name}" + (f" — {opp.job_role} (Mandatory)" if opp.job_role else " (Mandatory)"),
                        plain,
                        html_body=html,
                    )
                else:
                    token = self._create_interest_token(opp.id, student.id)
                    plain = self._student_notice(opp, student, token=token)
                    html  = self._student_notice_html(opp, student, token)
                    adapter.send_message(
                        student.email,
                        f"[Placement] Are you interested? — {opp.company_name}" + (f" / {opp.job_role}" if opp.job_role else ""),
                        plain,
                        html_body=html,
                    )
                notified += 1
                # Small delay to avoid Gmail SMTP rate-limiting on bulk sends
                time.sleep(0.5)
            except Exception as exc:
                logger.error("Failed to notify student %s: %s", student.email, exc)
                skipped += 1

        logger.info(
            "Eligibility notifications sent for opp %d (%s): %d notified, %d skipped",
            opportunity_id, opp.company_name, notified, skipped,
        )

        return {
            "opportunity_id": opportunity_id,
            "company": opp.company_name,
            "mandatory_status": opp.mandatory_status,
            "eligible_count": len(students),
            "notified": notified,
            "skipped": skipped,
        }

    # ------------------------------------------------------------------
    # Core pipeline
    # ------------------------------------------------------------------

    def _process_message(self, message, account: str | None = None) -> dict:
        orchestrator = PlacementWorkflowOrchestrator(self.db)
        workflow = None
        try:
            # ── F2: Forward original PO mail to Google Group immediately ──
            if not self.settings.dry_run and self.settings.allow_google_group_delivery:
                try:
                    GmailTestAdapter().forward_to_group(message, message.subject)
                    logger.info("F2: Forwarded PO mail to %s", self.settings.google_group_email)
                except Exception as exc:
                    logger.error("F2: Failed to forward to group: %s", exc)
            else:
                logger.info("[dry_run/disabled] Would forward '%s' to %s",
                            message.subject, self.settings.google_group_email)

            attachment_text, template, template_name = self._extract_attachments(message)
            opportunity, workflow = self._understand_and_store(message, attachment_text, orchestrator)

            # ── Save company Excel template to disk and record path ──────────
            if template:
                safe_co = "".join(c if c.isalnum() or c in "-_" else "_" for c in opportunity.company_name)
                template_path = Path(self.settings.export_directory) / f"template_{safe_co}_{opportunity.id}.xlsx"
                template_path.parent.mkdir(parents=True, exist_ok=True)
                template_path.write_bytes(template)
                opportunity.company_excel_template = str(template_path)
                self.db.commit()
                logger.info("Saved company Excel template: %s", template_path)
            eligible_results = orchestrator.evaluate_eligibility(opportunity.id)
            eligible_only = [r for r in eligible_results if r.eligible]
            students = self._load_students(eligible_only)

            report_plain, report_html, attachments = self._build_outputs(opportunity, eligible_only, students, template, template_name)
            planned_recipients, sent_recipients, student_notifications = self._deliver(
                opportunity, students, report_plain, report_html, attachments
            )
            GmailTestAdapter().mark_seen(message.message_id, account=account)

            # Mark workflow COMPLETED
            orchestrator.complete_workflow(workflow, {
                "eligible_count": len(eligible_only),
                "sent_to": sent_recipients,
                "student_notifications": student_notifications,
            })

            return {
                "message_id": message.message_id,
                "opportunity_id": opportunity.id,
                "workflow_id": workflow.id,
                "classification": opportunity.mandatory_status,
                "eligible_count": len(eligible_only),
                "sent_to": sent_recipients,
                "planned_recipients": planned_recipients,
                "dry_run": self.settings.dry_run,
                "report": report_plain,
                "attachments": [item[0] for item in attachments],
                "student_notifications": student_notifications,
                "interest_tokens_created": (
                    self._optional_token_count(opportunity.id)
                    if opportunity.mandatory_status == "OPTIONAL" else 0
                ),
            }

        except Exception as exc:
            if workflow:
                orchestrator._fail_workflow(workflow, str(exc))
            raise

    # ------------------------------------------------------------------
    # Attachment handling
    # ------------------------------------------------------------------

    def _extract_attachments(self, message) -> tuple[str, bytes | None, str]:
        extractor = AttachmentTextExtractor()
        attachment_text: list[str] = []
        template: bytes | None = None
        template_name = "eligible_students.xlsx"

        for filename, mime_type, content in message.attachments:
            if len(content) > self.settings.attachment_max_bytes:
                logger.warning("Skipping oversized attachment: %s (%d bytes)", filename, len(content))
                continue
            if self._is_excel(filename, mime_type):
                template = content
                template_name = filename
            try:
                attachment_text.append(extractor.extract_bytes(filename, content, mime_type))
            except ValueError:
                continue

        if template is None and self._company_requests_database(message.body):
            fallback = Path(__file__).resolve().parents[2] / "Database template.xlsx"
            if fallback.exists():
                template = fallback.read_bytes()
                template_name = fallback.name

        return "\n\n".join(attachment_text), template, template_name

    # ------------------------------------------------------------------
    # Analysis + storage
    # ------------------------------------------------------------------

    def _understand_and_store(self, message, attachment_text: str, orchestrator: PlacementWorkflowOrchestrator):
        return orchestrator.process_email(
            ProcessEmailRequest(
                message_id=message.message_id,
                sender=self.settings.po_email,
                recipient=self.settings.gmail_account,
                subject=message.subject,
                body=message.body,
                attachment_text=attachment_text,
                attachment_names=[item[0] for item in message.attachments],
            ),
            force_update=True,
        )

    # ------------------------------------------------------------------
    # Student loading
    # ------------------------------------------------------------------

    def _load_students(self, eligible_results) -> list[Student]:
        if not eligible_results:
            return []
        ids = [r.student_id for r in eligible_results]
        return list(self.db.scalars(select(Student).where(Student.id.in_(ids))))

    # ------------------------------------------------------------------
    # Output building
    # ------------------------------------------------------------------

    def _build_outputs(
        self,
        opportunity: PlacementOpportunity,
        eligible_results,
        students: list[Student],
        template: bytes | None,
        template_name: str,
    ) -> tuple[str, list]:
        attachments = []

        # Excel — build whenever there are eligible students
        export_rows = students if students else eligible_results
        if export_rows:
            filename, workbook_bytes = RegistrationExcelExporter().build(
                export_rows, template, template_name
            )
            attachments.append((
                filename,
                workbook_bytes,
                "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
            ))

        # Report text — show inline student list only when no Excel was built
        report_plain, report_html = self._report(
            opportunity, eligible_results, include_student_list=not attachments
        )

        # PDF summary report (only when we have a real opportunity object, not test stubs)
        if eligible_results and hasattr(opportunity, 'id'):
            try:
                pdf_bytes = build_placement_report_pdf(opportunity, eligible_results)
                safe_co = "".join(c if c.isalnum() or c in "-_" else "_" for c in opportunity.company_name)
                opp_id = getattr(opportunity, 'id', 0)
                attachments.append((f"Report_{safe_co}_{opp_id}.pdf", pdf_bytes, "application/pdf"))
            except Exception as exc:
                logger.warning("PDF generation failed: %s", exc)

        return report_plain, report_html, attachments

    # ------------------------------------------------------------------
    # Delivery
    # ------------------------------------------------------------------

    def _deliver(
        self,
        opportunity: PlacementOpportunity,
        students: list[Student],
        report_plain: str,
        report_html: str,
        attachments: list,
    ) -> tuple[list, list, int]:
        # Coordinator (Kumari mam) always receives the report + Excel
        planned_recipients: list[str] = [self.settings.coordinator_email]

        # Note: The Google Group already receives the original forwarded email (F2).
        # The eligible-students list (Excel + report) is NOT sent to the Google Group —
        # only the coordinator gets it.  Per-student eligibility notices go to each
        # eligible student individually below.

        if self.settings.dry_run:
            logger.info("[dry_run] Would send to: %s", planned_recipients)
            return planned_recipients, [], 0

        adapter = GmailTestAdapter()
        sent_recipients: list[str] = []

        # Send report + attachments to the coordinator only
        for recipient in planned_recipients:
            try:
                adapter.send_message(
                    recipient,
                    f"[Placement] {opportunity.company_name}" + (f" — {opportunity.job_role}" if opportunity.job_role else ""),
                    report_plain,
                    attachments,
                    html_body=report_html,
                )
                sent_recipients.append(recipient)
            except Exception as exc:
                logger.error("Failed to send to %s: %s", recipient, exc)

        # Per-student notifications
        import time
        student_notifications = 0
        for student in students:
            if not student.email:
                continue
            try:
                if opportunity.mandatory_status == "MANDATORY":
                    # Direct notice — no choice needed, HTML formatted
                    plain = self._student_notice(opportunity, student, token=None)
                    html  = self._student_notice_mandatory_html(opportunity, student)
                    adapter.send_message(
                        student.email,
                        f"[Placement] {opportunity.company_name}" + (f" — {opportunity.job_role} (Mandatory)" if opportunity.job_role else " (Mandatory)"),
                        plain,
                        html_body=html,
                    )
                else:
                    # OPTIONAL — include YES button (HTML) + plain text fallback
                    token = self._create_interest_token(opportunity.id, student.id)
                    plain = self._student_notice(opportunity, student, token=token)
                    html  = self._student_notice_html(opportunity, student, token)
                    adapter.send_message(
                        student.email,
                        f"[Placement] Are you interested? — {opportunity.company_name}" + (f" / {opportunity.job_role}" if opportunity.job_role else ""),
                        plain,
                        html_body=html,
                    )
                student_notifications += 1
                # Small delay to avoid Gmail SMTP rate-limiting on bulk sends
                time.sleep(0.5)
            except Exception as exc:
                logger.error("Failed to notify student %s: %s", student.email, exc)

        return planned_recipients, sent_recipients, student_notifications

    # ------------------------------------------------------------------
    # Interest token helpers
    # ------------------------------------------------------------------

    def _create_interest_token(self, opportunity_id: int, student_id: int) -> str:
        from app.models import PlacementOpportunity
        from datetime import timezone, timedelta

        token_service = InterestTokenService()

        # F7: TTL = deadline - 30min - now; fall back to settings.token_ttl_minutes
        opp = self.db.get(PlacementOpportunity, opportunity_id)
        if opp and opp.registration_deadline:
            deadline_utc = opp.registration_deadline.replace(tzinfo=timezone.utc)
            cutoff = deadline_utc - timedelta(minutes=30)
            now = __import__("datetime").datetime.now(timezone.utc)
            ttl_minutes = max(int((cutoff - now).total_seconds() / 60), 30)
        else:
            ttl_minutes = self.settings.token_ttl_minutes

        token, _ = token_service.create(opportunity_id, student_id, ttl_minutes=ttl_minutes)

        interest = self.db.scalar(
            select(StudentInterest).where(
                StudentInterest.opportunity_id == opportunity_id,
                StudentInterest.student_id == student_id,
            )
        )
        if interest is None:
            interest = StudentInterest(opportunity_id=opportunity_id, student_id=student_id)
            self.db.add(interest)
        interest.response_token_hash = token_service.hash(token)
        self.db.commit()
        return token

    def _optional_token_count(self, opportunity_id: int) -> int:
        return self.db.query(StudentInterest).filter_by(opportunity_id=opportunity_id).count()

    # ------------------------------------------------------------------
    # Message composers
    # ------------------------------------------------------------------

    def _student_notice(self, opportunity: PlacementOpportunity, student: Student, token: str | None) -> str:
        deadline_str = self._deadline_text(opportunity)
        name = getattr(student, 'name', 'Student')
        lines = [
            f"Dear {name},",
            "",
            "You are eligible for the following placement drive:",
            "",
            f"  Company      : {opportunity.company_name}",
        ]
        if getattr(opportunity, 'job_role', None):
            lines.append(f"  Role         : {opportunity.job_role}")
        lines += [
            f"  Package      : {getattr(opportunity, 'salary_package', None) or 'Not specified'}",
            f"  Location     : {getattr(opportunity, 'location', None) or 'Not specified'}",
            f"  Deadline     : {deadline_str}",
            "",
        ]
        test_details = getattr(opportunity, 'test_details', None)
        interview_details = getattr(opportunity, 'interview_details', None)
        if test_details:
            lines += ["Assessment Details:", test_details, ""]
        if interview_details:
            lines += ["Interview Details:", interview_details, ""]

        if token:
            lines += [
                "This is an OPTIONAL drive. Please confirm your interest by clicking the link below:",
                "",
                f"  ✅ YES, I am interested : {self._interest_url(token, 'yes')}",
                "",
                "If you do not click the link, you will be considered NOT interested.",
            ]
        else:
            lines += [
                "This is a MANDATORY drive. Your participation is required.",
                "Please prepare accordingly and register before the deadline.",
            ]

        lines += ["", "— Placement Cell, AIML Department", f"  {self.settings.gmail_account}"]
        return "\n".join(lines)

    def _interest_url(self, token: str, response: str) -> str:
        return f"{self.settings.public_api_base_url.rstrip('/')}/api/interest/{token}/{response}"

    def _student_notice_mandatory_html(self, opportunity: PlacementOpportunity, student: Student) -> str:
        """HTML email for mandatory drives — no interest button, informational only."""
        from app.services.deadline_parser import fmt_ist
        deadline_str = fmt_ist(opportunity.registration_deadline) if opportunity.registration_deadline else (
            opportunity.additional_information.split("Deadline:")[-1].strip()
            if opportunity.additional_information and "Deadline:" in opportunity.additional_information
            else "Not specified"
        )
        name = getattr(student, 'name', 'Student')

        # Build detail rows
        rows = f"<tr><td class='lbl'>Company</td><td class='val'><strong>{opportunity.company_name}</strong></td></tr>"
        if getattr(opportunity, 'job_role', None):
            rows += f"<tr><td class='lbl'>Role</td><td class='val'>{opportunity.job_role}</td></tr>"
        if getattr(opportunity, 'salary_package', None):
            rows += f"<tr><td class='lbl'>Package</td><td class='val'>{opportunity.salary_package}</td></tr>"
        if getattr(opportunity, 'location', None):
            rows += f"<tr><td class='lbl'>Location</td><td class='val'>{opportunity.location}</td></tr>"
        rows += f"<tr><td class='lbl'>Deadline</td><td class='val deadline'>{deadline_str}</td></tr>"

        def _fmt_section(text: str) -> str:
            import re as _re
            lines = [l.strip() for l in text.strip().splitlines() if l.strip()]
            # If only one block (no newlines), split at sentence boundaries so each
            # complete thought becomes its own list item instead of one long run-on.
            if len(lines) == 1:
                sentences = _re.split(r'(?<=[.!?])\s+(?=[A-Z0-9])', lines[0])
                sentences = [s.strip().lstrip('0123456789.-) ').strip() for s in sentences if s.strip()]
                if len(sentences) <= 1:
                    return f"<p style='margin:0'>{lines[0]}</p>"
                lines = sentences
            else:
                lines = [l.lstrip('0123456789.-) ') for l in lines]
            items = "".join(f"<li>{l}</li>" for l in lines if l)
            return f"<ol style='margin:8px 0 0 16px;padding:0'>{items}</ol>"

        extra = ""
        if getattr(opportunity, 'test_details', None):
            extra += f"""
            <div class='info-box'>
              <div class='info-title'>📋 Selection Process</div>
              {_fmt_section(opportunity.test_details)}
            </div>"""
        if getattr(opportunity, 'interview_details', None):
            extra += f"""
            <div class='info-box'>
              <div class='info-title'>🎯 Interview Details</div>
              {_fmt_section(opportunity.interview_details)}
            </div>"""

        return f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mandatory Placement Drive — {opportunity.company_name}</title>
<style>
  * {{ box-sizing: border-box; margin: 0; padding: 0; }}
  body {{ font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
          background: #eef2f7; padding: 24px 12px; color: #2d3748; }}
  .wrap {{ max-width: 580px; margin: 0 auto; }}
  /* Header — deep red/maroon gradient to signal mandatory */
  .header {{ background: linear-gradient(135deg, #6b0f1a 0%, #c0392b 100%);
             border-radius: 12px 12px 0 0; padding: 30px 32px; color: #fff; }}
  .header-tag {{ font-size: 11px; letter-spacing: 2px; text-transform: uppercase;
                 opacity: .8; margin-bottom: 8px; }}
  .header h1 {{ font-size: 24px; font-weight: 700; line-height: 1.3; }}
  .header-sub {{ font-size: 13px; opacity: .75; margin-top: 6px; }}
  /* Card */
  .card {{ background: #fff; padding: 28px 32px; }}
  .greeting {{ font-size: 15px; color: #4a5568; margin-bottom: 20px; line-height: 1.6; }}
  /* Detail table */
  .detail-table {{ width: 100%; border-collapse: collapse; margin-bottom: 22px; }}
  .detail-table tr:last-child td {{ border-bottom: none; }}
  .lbl {{ font-size: 12px; font-weight: 700; color: #718096; text-transform: uppercase;
          letter-spacing: .6px; padding: 10px 12px 10px 0; width: 36%;
          border-bottom: 1px solid #edf2f7; vertical-align: top; }}
  .val {{ font-size: 14px; color: #2d3748; padding: 10px 0;
          border-bottom: 1px solid #edf2f7; }}
  .deadline {{ color: #c53030; font-weight: 700; font-size: 15px; }}
  /* Info boxes */
  .info-box {{ background: #f7faff; border: 1px solid #bee3f8;
               border-left: 4px solid #3182ce; border-radius: 0 8px 8px 0;
               padding: 14px 16px; margin-bottom: 14px; font-size: 13px;
               color: #2c5282; line-height: 1.7; }}
  .info-title {{ font-weight: 700; font-size: 12px; text-transform: uppercase;
                 letter-spacing: .8px; color: #2b6cb0; margin-bottom: 8px; }}
  .info-box li {{ margin-bottom: 3px; }}
  /* Action notice */
  .action-wrap {{ text-align: center; padding: 24px 0 16px; }}
  .action-notice {{ display: inline-block; background: #fff5f5;
                    border: 2px solid #feb2b2; border-radius: 10px;
                    padding: 16px 28px; font-size: 14px; font-weight: 700;
                    color: #c53030; letter-spacing: .2px; }}
  /* Footer */
  .footer {{ background: #f7fafc; border-radius: 0 0 12px 12px;
             padding: 16px 32px; text-align: center; font-size: 12px;
             color: #a0aec0; border-top: 1px solid #e2e8f0; }}
</style>
</head>
<body>
<div class="wrap">
  <div class="header">
    <div class="header-tag">🔴 Mandatory Placement Drive</div>
    <h1>{opportunity.company_name}</h1>
    <div class="header-sub">AIML Department &nbsp;·&nbsp; GSSSIETW, Mysore</div>
  </div>
  <div class="card">
    <p class="greeting">Dear <strong>{name}</strong>,<br>
    You are eligible for the following <strong>mandatory</strong> placement drive. Your participation is required — please prepare accordingly and register before the deadline.</p>

    <table class="detail-table">
      {rows}
    </table>

    {extra}

    <div class="action-wrap">
      <div class="action-notice">
        📌 &nbsp; Please register before the deadline
      </div>
    </div>
  </div>
  <div class="footer">
    Placement Cell &nbsp;·&nbsp; AIML Department &nbsp;·&nbsp; {self.settings.gmail_account}
  </div>
</div>
</body>
</html>"""

    def _student_notice_html(self, opportunity: PlacementOpportunity, student: Student, token: str) -> str:
        """HTML email with a YES button for optional drives."""
        from app.services.deadline_parser import fmt_ist
        deadline_str = fmt_ist(opportunity.registration_deadline) if opportunity.registration_deadline else (
            opportunity.additional_information.split("Deadline:")[-1].strip()
            if opportunity.additional_information and "Deadline:" in opportunity.additional_information
            else "Not specified"
        )
        name = getattr(student, 'name', 'Student')
        yes_url = self._interest_url(token, 'yes')

        # Build detail rows
        rows = f"<tr><td class='lbl'>Company</td><td class='val'><strong>{opportunity.company_name}</strong></td></tr>"
        if getattr(opportunity, 'job_role', None):
            rows += f"<tr><td class='lbl'>Role</td><td class='val'>{opportunity.job_role}</td></tr>"
        if getattr(opportunity, 'salary_package', None):
            rows += f"<tr><td class='lbl'>Package</td><td class='val'>{opportunity.salary_package}</td></tr>"
        if getattr(opportunity, 'location', None):
            rows += f"<tr><td class='lbl'>Location</td><td class='val'>{opportunity.location}</td></tr>"
        rows += f"<tr><td class='lbl'>Deadline</td><td class='val deadline'>{deadline_str}</td></tr>"

        # Format assessment details as a clean numbered/bulleted list if multiline
        def _fmt_section(text: str) -> str:
            import re as _re
            lines = [l.strip() for l in text.strip().splitlines() if l.strip()]
            # If only one block (no newlines), split at sentence boundaries so each
            # complete thought becomes its own list item instead of one long run-on.
            if len(lines) == 1:
                # Split on '. ' or '.\n' followed by a capital letter, or on numbered
                # markers like "1." / "2." at the start of a sentence.
                sentences = _re.split(r'(?<=[.!?])\s+(?=[A-Z0-9])', lines[0])
                sentences = [s.strip().lstrip('0123456789.-) ').strip() for s in sentences if s.strip()]
                if len(sentences) <= 1:
                    # Still just one sentence — render as a plain paragraph
                    return f"<p style='margin:0'>{lines[0]}</p>"
                lines = sentences
            else:
                lines = [l.lstrip('0123456789.-) ') for l in lines]
            items = "".join(f"<li>{l}</li>" for l in lines if l)
            return f"<ol style='margin:8px 0 0 16px;padding:0'>{items}</ol>"

        extra = ""
        if getattr(opportunity, 'test_details', None):
            extra += f"""
            <div class='info-box'>
              <div class='info-title'>📋 Selection Process</div>
              {_fmt_section(opportunity.test_details)}
            </div>"""
        if getattr(opportunity, 'interview_details', None):
            extra += f"""
            <div class='info-box'>
              <div class='info-title'>🎯 Interview Details</div>
              {_fmt_section(opportunity.interview_details)}
            </div>"""

        return f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Placement Drive — {opportunity.company_name}</title>
<style>
  * {{ box-sizing: border-box; margin: 0; padding: 0; }}
  body {{ font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
          background: #eef2f7; padding: 24px 12px; color: #2d3748; }}
  .wrap {{ max-width: 580px; margin: 0 auto; }}
  /* Header */
  .header {{ background: linear-gradient(135deg, #0f2c52 0%, #1e5fa8 100%);
             border-radius: 12px 12px 0 0; padding: 30px 32px; color: #fff; }}
  .header-tag {{ font-size: 11px; letter-spacing: 2px; text-transform: uppercase;
                 opacity: .7; margin-bottom: 8px; }}
  .header h1 {{ font-size: 24px; font-weight: 700; line-height: 1.3; }}
  .header-sub {{ font-size: 13px; opacity: .75; margin-top: 6px; }}
  /* Card */
  .card {{ background: #fff; padding: 28px 32px; }}
  .greeting {{ font-size: 15px; color: #4a5568; margin-bottom: 20px; line-height: 1.6; }}
  /* Detail table */
  .detail-table {{ width: 100%; border-collapse: collapse; margin-bottom: 22px; }}
  .detail-table tr:last-child td {{ border-bottom: none; }}
  .lbl {{ font-size: 12px; font-weight: 700; color: #718096; text-transform: uppercase;
          letter-spacing: .6px; padding: 10px 12px 10px 0; width: 36%;
          border-bottom: 1px solid #edf2f7; vertical-align: top; }}
  .val {{ font-size: 14px; color: #2d3748; padding: 10px 0;
          border-bottom: 1px solid #edf2f7; }}
  .deadline {{ color: #c53030; font-weight: 700; font-size: 15px; }}
  /* Info boxes */
  .info-box {{ background: #f7faff; border: 1px solid #bee3f8;
               border-left: 4px solid #3182ce; border-radius: 0 8px 8px 0;
               padding: 14px 16px; margin-bottom: 14px; font-size: 13px;
               color: #2c5282; line-height: 1.7; }}
  .info-title {{ font-weight: 700; font-size: 12px; text-transform: uppercase;
                 letter-spacing: .8px; color: #2b6cb0; margin-bottom: 8px; }}
  .info-box li {{ margin-bottom: 3px; }}
  /* CTA */
  .cta-wrap {{ text-align: center; padding: 28px 0 16px; }}
  .cta-label {{ font-size: 13px; color: #718096; margin-bottom: 16px; }}
  .btn-yes {{ display: inline-block; text-decoration: none;
              background: linear-gradient(135deg, #276749 0%, #38a169 100%);
              color: #ffffff !important; font-size: 16px; font-weight: 700;
              padding: 16px 52px; border-radius: 50px;
              box-shadow: 0 6px 20px rgba(56,161,105,.40);
              letter-spacing: .4px; }}
  .fallback-link {{ font-size: 11px; color: #a0aec0; word-break: break-all;
                    margin-top: 12px; }}
  .notice {{ font-size: 12px; color: #a0aec0; text-align: center;
             padding: 8px 0 4px; line-height: 1.6; }}
  /* Footer */
  .footer {{ background: #f7fafc; border-radius: 0 0 12px 12px;
             padding: 16px 32px; text-align: center; font-size: 12px;
             color: #a0aec0; border-top: 1px solid #e2e8f0; }}
</style>
</head>
<body>
<div class="wrap">
  <div class="header">
    <div class="header-tag">Placement Drive</div>
    <h1>{opportunity.company_name}</h1>
    <div class="header-sub">AIML Department &nbsp;·&nbsp; GSSSIETW, Mysore</div>
  </div>
  <div class="card">
    <p class="greeting">Dear <strong>{name}</strong>,<br>
    You are eligible for the following placement drive. Please confirm your interest before the deadline closes.</p>

    <table class="detail-table">
      {rows}
    </table>

    {extra}

    <div class="cta-wrap">
      <p class="cta-label">Are you interested in this drive?</p>
      <a href="{yes_url}" class="btn-yes">✅ &nbsp; Yes, I'm Interested!</a>
      <p class="fallback-link">Can't click? Open this link: {yes_url}</p>
    </div>
    <p class="notice">
      Not clicking before the deadline means you are <strong>not interested</strong>.<br>
      This link expires 30 minutes before the deadline.
    </p>
  </div>
  <div class="footer">
    Placement Cell &nbsp;·&nbsp; AIML Department &nbsp;·&nbsp; {self.settings.gmail_account}
  </div>
</div>
</body>
</html>"""

    # ------------------------------------------------------------------
    # Text report
    # ------------------------------------------------------------------

    @staticmethod
    def _report(opportunity: PlacementOpportunity, eligible, include_student_list: bool = True) -> tuple[str, str]:
        """Return (plain_text, html) body for the coordinator report email."""
        from app.services.deadline_parser import fmt_ist
        from app.core.config import get_settings

        inbox = get_settings().gmail_account
        company = opportunity.company_name
        role = getattr(opportunity, "job_role", None)
        package = getattr(opportunity, "salary_package", None) or "Not specified"
        classification = getattr(opportunity, "mandatory_status", "OPTIONAL")
        deadline_str = fmt_ist(opportunity.registration_deadline) if opportunity.registration_deadline else "Not specified"
        count = len(eligible)

        # ── Plain-text fallback ─────────────────────────────────────────
        plain_lines = [
            "Placement Agent Report",
            "=" * 42,
            "",
            f"Company        : {company}",
        ]
        if role:
            plain_lines.append(f"Role           : {role}")
        plain_lines += [
            f"Package        : {package}",
            f"Eligible count : {count}",
            "",
        ]
        if include_student_list and eligible:
            plain_lines += ["Eligible Students:", "-" * 42]
            for idx, s in enumerate(eligible, 1):
                plain_lines.append(
                    f"  {idx:>3}. {s.name} | {s.usn} | {s.email or 'no email'} | {s.dept or ''} | CGPA: {s.cgpa or 'N/A'}"
                )
        elif not include_student_list:
            plain_lines += [
                "The complete eligible-student list is attached as an Excel workbook.",
                "Student details are not sent to companies by this system.",
            ]
        else:
            plain_lines.append("No eligible students found.")
        plain_lines += [
            "",
            "Full details and Excel roster are attached.",
            "",
            f"— Placement AI System | {inbox}",
        ]
        plain_text = "\n".join(plain_lines)

        # ── HTML body ───────────────────────────────────────────────────
        role_row = f'<tr><td class="label">Role</td><td class="value">{role}</td></tr>' if role else ""
        classification_color = "#c0392b" if classification == "MANDATORY" else "#27ae60"

        if include_student_list and eligible:
            student_rows = "".join(
                f'<tr style="background:{"#f8fafc" if idx % 2 == 0 else "#fff"}">'
                f'<td style="padding:7px 10px;color:#6b7280;">{idx}</td>'
                f'<td style="padding:7px 10px;">{s.name}</td>'
                f'<td style="padding:7px 10px;font-family:monospace;">{s.usn}</td>'
                f'<td style="padding:7px 10px;">{s.dept or ""}</td>'
                f'<td style="padding:7px 10px;">{s.cgpa or "N/A"}</td>'
                f'</tr>'
                for idx, s in enumerate(eligible, 1)
            )
            student_section = f"""
    <p style="font-size:14px;color:#444;margin:0 0 10px;font-weight:600;">Eligible Students</p>
    <div style="overflow-x:auto;margin-bottom:24px;">
      <table style="width:100%;border-collapse:collapse;font-size:13px;">
        <thead>
          <tr style="background:#1F4E79;color:#fff;">
            <th style="padding:8px 10px;text-align:left;">#</th>
            <th style="padding:8px 10px;text-align:left;">Name</th>
            <th style="padding:8px 10px;text-align:left;">USN</th>
            <th style="padding:8px 10px;text-align:left;">Department</th>
            <th style="padding:8px 10px;text-align:left;">CGPA</th>
          </tr>
        </thead>
        <tbody>{student_rows}</tbody>
      </table>
    </div>"""
        elif not include_student_list:
            student_section = """
    <div style="background:#eaf6ff;border-left:4px solid #2e86de;border-radius:6px;padding:14px 18px;margin-bottom:24px;font-size:14px;color:#1F4E79;">
      📎 The complete eligible-student list is attached as an Excel workbook.<br>
      <span style="font-size:12px;color:#5a7fa8;">Student details are not sent to companies by this system.</span>
    </div>"""
        else:
            student_section = """
    <div style="background:#fff8e1;border-left:4px solid #f39c12;border-radius:6px;padding:14px 18px;margin-bottom:24px;font-size:14px;color:#7d6608;">
      ⚠️ No eligible students found for this drive.
    </div>"""

        html = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<style>
  body {{ font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1a1a2e; }}
  .card {{ background: #fff; border-radius: 10px; max-width: 660px; margin: 0 auto; box-shadow: 0 2px 12px rgba(0,0,0,0.10); overflow: hidden; }}
  .header {{ background: linear-gradient(135deg, #1F4E79 0%, #2e86de 100%); padding: 28px 32px; color: #fff; }}
  .header h1 {{ margin: 0 0 6px; font-size: 20px; font-weight: 700; }}
  .header p {{ margin: 0; font-size: 13px; opacity: 0.85; }}
  .badge {{ display: inline-block; border-radius: 20px; padding: 3px 12px; font-size: 12px; font-weight: 700; margin-top: 10px; }}
  .body {{ padding: 28px 32px; }}
  table.info {{ width: 100%; border-collapse: collapse; margin: 16px 0 24px; }}
  table.info td {{ padding: 9px 12px; font-size: 14px; border-bottom: 1px solid #eef0f4; }}
  td.label {{ color: #6b7280; font-weight: 600; width: 36%; white-space: nowrap; }}
  td.value {{ color: #1a1a2e; font-weight: 500; }}
  .count-box {{ background: #eef6ff; border-left: 4px solid #2e86de; border-radius: 6px; padding: 14px 18px; margin: 0 0 24px; font-size: 15px; color: #1F4E79; font-weight: 700; }}
  .footer {{ background: #f8fafc; border-top: 1px solid #eef0f4; padding: 16px 32px; font-size: 12px; color: #9ca3af; text-align: center; }}
</style>
</head>
<body>
<div class="card">
  <div class="header">
    <h1>📋 Placement Agent Report</h1>
    <p>{company}{(" — " + role) if role else ""}</p>
    <span class="badge" style="background:{"rgba(192,57,43,0.35)" if classification == "MANDATORY" else "rgba(39,174,96,0.35)"}; color:#fff;">
      {"🔴 MANDATORY" if classification == "MANDATORY" else "🟢 OPTIONAL"}
    </span>
  </div>
  <div class="body">
    <p style="font-size:14px;color:#444;margin:0 0 16px;">Dear Co-Ordinator,</p>
    <p style="font-size:14px;color:#444;margin:0 0 16px;">Below is the eligibility report for the placement drive received from <strong>{company}</strong>. Please find the Excel roster and PDF summary attached.</p>
    <table class="info">
      <tr><td class="label">Company</td><td class="value">{company}</td></tr>
      {role_row}
      <tr><td class="label">Package</td><td class="value">{package}</td></tr>
      <tr><td class="label">Deadline</td><td class="value">{deadline_str}</td></tr>
      <tr><td class="label">Classification</td><td class="value" style="color:{classification_color};font-weight:700;">{classification}</td></tr>
    </table>
    <div class="count-box">🎓 Eligible Students: {count}</div>
    {student_section}
    <p style="color:#888;font-size:13px;">Full details and Excel roster are attached.</p>
  </div>
  <div class="footer">
    Sent automatically by the Placement AI System &mdash; {inbox}
  </div>
</div>
</body>
</html>"""
        return plain_text, html

    # ------------------------------------------------------------------
    # Static helpers
    # ------------------------------------------------------------------

    @staticmethod
    def _deadline_text(opportunity: PlacementOpportunity) -> str:
        from app.services.deadline_parser import fmt_ist
        if opportunity.registration_deadline:
            return fmt_ist(opportunity.registration_deadline)
        additional = opportunity.additional_information or ""
        match = re.search(r"Deadline:\s*(.+)", additional)
        return match.group(1).strip() if match else "Not specified"

    @staticmethod
    def _is_excel(filename: str, mime_type: str) -> bool:
        return filename.casefold().endswith(".xlsx") or mime_type in {
            "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
            "application/vnd.ms-excel",
        }

    @staticmethod
    def _company_requests_database(body: str) -> bool:
        return bool(re.search(
            r"database|prescribed\s+format|specified\s+format|share\s+the\s+details|submit\s+their\s+details",
            body,
            re.IGNORECASE,
        ))
