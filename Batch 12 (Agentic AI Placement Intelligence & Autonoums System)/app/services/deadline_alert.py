"""
Deadline alert service.

Scans all active PlacementOpportunity rows with a registration_deadline and,
for each configured alert window (default: 1440 min / 60 min / 30 min before
deadline), sends a summary email to the coordinator if the alert
has not already been sent.

A sent-alert is tracked in the DeadlineAlert table so restarts / multiple
scheduler ticks never duplicate notifications.
"""

from __future__ import annotations

import logging
from datetime import UTC, datetime

from sqlalchemy import select
from sqlalchemy.orm import Session

from app.core.config import get_settings
from app.models import DeadlineAlert, PlacementOpportunity, Registration, StudentInterest
from app.services.gmail_test import GmailTestAdapter

logger = logging.getLogger(__name__)


class DeadlineAlertService:
    """Check all upcoming deadlines and fire alerts when the window is reached."""

    def __init__(self, db: Session) -> None:
        self.db = db
        self.settings = get_settings()

    # ------------------------------------------------------------------
    # Public entry point called by the scheduler every minute
    # ------------------------------------------------------------------

    def run(self) -> list[dict]:
        """Fire any due alerts and return a list of actions taken."""
        fired: list[dict] = []
        now = datetime.now(UTC).replace(tzinfo=None)  # naive UTC to match DB

        opportunities = self.db.scalars(
            select(PlacementOpportunity).where(
                PlacementOpportunity.registration_deadline.is_not(None),
                PlacementOpportunity.status != "CLOSED",
            )
        ).all()

        for opp in opportunities:
            deadline: datetime = opp.registration_deadline  # type: ignore[assignment]
            if deadline <= now:
                # Deadline passed — if T-30min Excel was never sent, send it now (missed delivery)
                if not self._already_sent(opp.id, 30):
                    logger.info(
                        "Deadline passed for opp %d (%s) but T-30min Excel never sent — sending now",
                        opp.id, opp.company_name,
                    )
                    result = self._send_alert(opp, 30, 0)
                    fired.append(result)
                # Mark closed so we stop checking it
                if opp.status != "CLOSED":
                    opp.status = "CLOSED"
                    self.db.commit()
                continue

            minutes_remaining = (deadline - now).total_seconds() / 60

            for alert_minutes in self.settings.deadline_alert_values:
                if minutes_remaining <= alert_minutes:
                    if not self._already_sent(opp.id, alert_minutes):
                        result = self._send_alert(opp, alert_minutes, minutes_remaining)
                        fired.append(result)

        return fired

    # ------------------------------------------------------------------
    # Internal helpers
    # ------------------------------------------------------------------

    def _already_sent(self, opportunity_id: int, alert_minutes: int) -> bool:
        """Return True if this alert has already been attempted (sent OR failed).

        Matching on any recorded attempt — not just sent=True — prevents the
        scheduler from retrying indefinitely when the send fails (e.g. Gmail
        daily quota exceeded), which would produce a tight error loop.
        """
        row = self.db.scalar(
            select(DeadlineAlert).where(
                DeadlineAlert.opportunity_id == opportunity_id,
                DeadlineAlert.alert_minutes == alert_minutes,
            )
        )
        return row is not None

    def _send_alert(self, opp: PlacementOpportunity, alert_minutes: int, minutes_remaining: float) -> dict:
        from sqlalchemy import func
        interested_count = self.db.scalar(
            select(func.count(StudentInterest.id)).where(
                StudentInterest.opportunity_id == opp.id,
                StudentInterest.status == "INTERESTED",
            )
        ) or 0
        registered_count = self.db.scalar(
            select(func.count(Registration.id)).where(
                Registration.opportunity_id == opp.id,
            )
        ) or 0

        sent = False
        excel_sent = False

        # Record the attempt immediately so the scheduler never retries this
        # window, even if the send fails (e.g. Gmail daily quota exceeded).
        alert_row = DeadlineAlert(
            opportunity_id=opp.id,
            alert_minutes=alert_minutes,
            sent_at=datetime.now(UTC).replace(tzinfo=None),
            sent=False,  # updated to True below if send succeeds
            recipient=self.settings.coordinator_email,
        )
        self.db.add(alert_row)
        self.db.commit()

        if alert_minutes == 30:
            # ── T-30min: send ONLY the final Excel — no text alert ───────────
            excel_sent = self._send_excel_to_hod(opp, interested_count)
            sent = excel_sent
        else:
            # ── T-60min (or any other): send ONLY the text reminder alert ────
            label = self._minutes_label(alert_minutes)
            role_part = f" / {opp.job_role}" if opp.job_role else ""
            subject = f"[Placement Reminder] {label} left — {opp.company_name}{role_part}"

            if not self.settings.dry_run:
                try:
                    html_body = self._compose_alert_body(opp, label, minutes_remaining, interested_count, registered_count)
                    plain_body = (
                        f"Placement Deadline Alert\n"
                        f"{'=' * 40}\n\n"
                        f"Company       : {opp.company_name}\n"
                        + (f"Role          : {opp.job_role}\n" if opp.job_role else "")
                        + f"Time remaining: {label} ({round(minutes_remaining)} minutes)\n"
                        f"Interested    : {interested_count}\n"
                        f"Registered    : {registered_count}\n\n"
                        f"— Placement AI System\n  {self.settings.coordinator_email}"
                    )
                    GmailTestAdapter().send_message(
                        self.settings.coordinator_email,
                        subject,
                        plain_body,
                        html_body=html_body,
                    )
                    sent = True
                except Exception as exc:
                    logger.error("Failed to send deadline alert for opp %d: %s", opp.id, exc)
            else:
                logger.info("[dry_run] Would send deadline alert: %s → %s", subject, self.settings.coordinator_email)
                sent = True

        # Update the row with the final sent status
        alert_row.sent = sent
        self.db.commit()

        return {
            "opportunity_id": opp.id,
            "company": opp.company_name,
            "role": opp.job_role,
            "alert_minutes": alert_minutes,
            "minutes_remaining": round(minutes_remaining, 1),
            "interested_students": interested_count,
            "sent": sent,
            "excel_sent": excel_sent,
            "dry_run": self.settings.dry_run,
        }

    def _send_excel_to_hod(self, opp: PlacementOpportunity, interested_count: int) -> bool:
        """F6 (MANDATORY) / F9 (OPTIONAL): build and email the final Excel to PO at T-30min."""
        from app.services.interest_report import InterestReportService
        try:
            svc = InterestReportService(self.db)
            if opp.mandatory_status == "MANDATORY":
                # F6: all eligible students
                result = svc.send_eligible_students(opp.id)
                logger.info(
                    "F6: T-30min Excel sent for MANDATORY drive %s — %d eligible students",
                    opp.company_name, result.get("eligible_count", 0),
                )
                return result.get("sent_to") is not None
            else:
                # F9: only students who clicked YES
                if interested_count == 0:
                    if not self.settings.dry_run:
                        no_interest_body = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<style>
  body {{ font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1a1a2e; }}
  .card {{ background: #ffffff; border-radius: 10px; max-width: 600px; margin: 0 auto; box-shadow: 0 2px 12px rgba(0,0,0,0.10); overflow: hidden; }}
  .header {{ background: linear-gradient(135deg, #7f8c8d 0%, #95a5a6 100%); padding: 28px 32px; color: #fff; }}
  .header h1 {{ margin: 0 0 6px; font-size: 20px; font-weight: 700; }}
  .header p {{ margin: 0; font-size: 13px; opacity: 0.85; }}
  .body {{ padding: 28px 32px; }}
  .body p {{ margin: 0 0 16px; font-size: 14px; line-height: 1.6; color: #444; }}
  table.info {{ width: 100%; border-collapse: collapse; margin: 16px 0 24px; }}
  table.info td {{ padding: 9px 12px; font-size: 14px; border-bottom: 1px solid #eef0f4; }}
  table.info td.label {{ color: #6b7280; font-weight: 600; width: 36%; white-space: nowrap; }}
  table.info td.value {{ color: #1a1a2e; font-weight: 500; }}
  .alert-box {{ background: #fff8e1; border-left: 4px solid #f39c12; border-radius: 6px; padding: 14px 18px; margin: 0 0 24px; font-size: 14px; color: #7d6608; }}
  .footer {{ background: #f8fafc; border-top: 1px solid #eef0f4; padding: 16px 32px; font-size: 12px; color: #9ca3af; text-align: center; }}
</style>
</head>
<body>
<div class="card">
  <div class="header">
    <h1>📭 No Interest Registered</h1>
    <p>Placement drive deadline reached with no responses</p>
  </div>
  <div class="body">
    <p>Dear Co-Ordinator,</p>
    <table class="info">
      <tr><td class="label">Company</td><td class="value">{opp.company_name}</td></tr>
      <tr><td class="label">Role</td><td class="value">{opp.job_role or 'Not specified'}</td></tr>
    </table>
    <div class="alert-box">⚠️ No students expressed interest in this drive before the deadline.</div>
    <p>No Excel report has been generated. You may want to follow up with eligible students directly.</p>
  </div>
  <div class="footer">
    Sent automatically by the Placement AI System &mdash; {self.settings.gmail_account}
  </div>
</div>
</body>
</html>"""
                        GmailTestAdapter().send_message(
                            self.settings.coordinator_email,
                            f"[Placement] No interest registered — {opp.company_name} / {opp.job_role}",
                            f"No students expressed interest for {opp.company_name} ({opp.job_role}) before the deadline.",
                            html_body=no_interest_body,
                        )
                    logger.info("F9: No YES responses for %s — notified PO", opp.company_name)
                    return True
                else:
                    result = svc.build_and_send(opp.id)
                    logger.info(
                        "F9: T-30min Excel sent for OPTIONAL drive %s — %d interested students",
                        opp.company_name, result.get("interested_count", 0),
                    )
                    return result.get("sent_to") is not None
        except Exception as exc:
            logger.error("Failed to send T-30min Excel for opp %d: %s", opp.id, exc)
            return False

    @staticmethod
    def _minutes_label(minutes: int) -> str:
        if minutes >= 1440:
            days = minutes // 1440
            return f"{days} day{'s' if days > 1 else ''}"
        if minutes >= 60:
            hours = minutes // 60
            return f"{hours} hour{'s' if hours > 1 else ''}"
        return f"{minutes} minutes"

    @staticmethod
    def _compose_alert_body(
        opp: PlacementOpportunity,
        label: str,
        minutes_remaining: float,
        interested: int,
        registered: int,
    ) -> str:
        from app.services.deadline_parser import fmt_ist
        deadline_str = fmt_ist(opp.registration_deadline)
        role_row = f'<tr><td class="label">Role</td><td class="value">{opp.job_role}</td></tr>' if opp.job_role else ""
        no_interest_warning = (
            '<div class="warn-box">⚠️ No students have expressed interest yet for this optional drive.</div>'
            if opp.mandatory_status == "OPTIONAL" and interested == 0
            else ""
        )
        inbox = get_settings().gmail_account
        return f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<style>
  body {{ font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1a1a2e; }}
  .card {{ background: #ffffff; border-radius: 10px; max-width: 600px; margin: 0 auto; box-shadow: 0 2px 12px rgba(0,0,0,0.10); overflow: hidden; }}
  .header {{ background: linear-gradient(135deg, #c0392b 0%, #e74c3c 100%); padding: 28px 32px; color: #fff; }}
  .header h1 {{ margin: 0 0 6px; font-size: 20px; font-weight: 700; letter-spacing: 0.3px; }}
  .header p {{ margin: 0; font-size: 13px; opacity: 0.85; }}
  .timer-badge {{ display: inline-block; background: rgba(255,255,255,0.25); border-radius: 20px; padding: 4px 14px; font-size: 13px; font-weight: 700; margin-top: 10px; }}
  .body {{ padding: 28px 32px; }}
  .body p {{ margin: 0 0 16px; font-size: 14px; line-height: 1.6; color: #444; }}
  table.info {{ width: 100%; border-collapse: collapse; margin: 16px 0 24px; }}
  table.info td {{ padding: 9px 12px; font-size: 14px; border-bottom: 1px solid #eef0f4; }}
  table.info td.label {{ color: #6b7280; font-weight: 600; width: 40%; white-space: nowrap; }}
  table.info td.value {{ color: #1a1a2e; font-weight: 500; }}
  .stats {{ display: flex; gap: 16px; margin: 0 0 24px; }}
  .stat-box {{ flex: 1; background: #f0f7ff; border-radius: 8px; padding: 14px; text-align: center; }}
  .stat-box.orange {{ background: #fff3e0; }}
  .stat-num {{ font-size: 26px; font-weight: 700; color: #1F4E79; }}
  .stat-box.orange .stat-num {{ color: #e67e22; }}
  .stat-label {{ font-size: 12px; color: #6b7280; margin-top: 4px; }}
  .warn-box {{ background: #fff8e1; border-left: 4px solid #f39c12; border-radius: 6px; padding: 14px 18px; margin: 0 0 24px; font-size: 14px; color: #7d6608; }}
  .footer {{ background: #f8fafc; border-top: 1px solid #eef0f4; padding: 16px 32px; font-size: 12px; color: #9ca3af; text-align: center; }}
</style>
</head>
<body>
<div class="card">
  <div class="header">
    <h1>⏰ Placement Deadline Alert</h1>
    <p>{opp.company_name}{(' — ' + opp.job_role) if opp.job_role else ''}</p>
    <span class="timer-badge">🕐 {label} remaining</span>
  </div>
  <div class="body">
    <p>Dear Co-Ordinator,</p>
    <p>This is an automated reminder. The registration deadline for the drive below is approaching.</p>
    <table class="info">
      <tr><td class="label">Company</td><td class="value">{opp.company_name}</td></tr>
      {role_row}
      <tr><td class="label">Deadline</td><td class="value">{deadline_str}</td></tr>
      <tr><td class="label">Time Remaining</td><td class="value"><strong>{label}</strong> ({round(minutes_remaining)} minutes)</td></tr>
      <tr><td class="label">Classification</td><td class="value">{opp.mandatory_status}</td></tr>
    </table>
    <div class="stats">
      <div class="stat-box">
        <div class="stat-num">{interested}</div>
        <div class="stat-label">Interested (clicked YES)</div>
      </div>
      <div class="stat-box orange">
        <div class="stat-num">{registered}</div>
        <div class="stat-label">Registered</div>
      </div>
    </div>
    {no_interest_warning}
    <p style="color:#888; font-size:13px;">This alert was sent automatically by the Placement AI system.</p>
  </div>
  <div class="footer">
    Sent automatically by the Placement AI System &mdash; {inbox}
  </div>
</div>
</body>
</html>"""
