"""
PlacementWorkflowOrchestrator
─────────────────────────────
Coordinates the multi-step processing pipeline for a single placement email:

  RECEIVED → ANALYZED → ELIGIBILITY_PROCESSING → ELIGIBILITY_COMPLETED → COMPLETED
                                                                         └→ FAILED

WorkflowRun.status is set to COMPLETED or FAILED, and completed_at is always
populated on exit so the run record tells the full story.
"""

from __future__ import annotations

import logging
from datetime import UTC, datetime

from sqlalchemy.orm import Session

from app.models import WorkflowRun
from app.agents.classification_agent import OpportunityClassificationAgent
from app.repositories.eligibility import EligibilityRepository
from app.repositories.opportunities import OpportunityRepository
from app.schemas.placement import OpportunityCreate, ProcessEmailRequest
from app.services.analysis import PlacementEmailAnalysisAgent
from app.services.deadline_parser import parse_deadline
from app.core.config import get_settings

logger = logging.getLogger(__name__)


class PlacementWorkflowOrchestrator:
    def __init__(self, db: Session):
        self.db = db
        self.opportunities = OpportunityRepository(db)
        self.analyzer = PlacementEmailAnalysisAgent()
        self.classifier = OpportunityClassificationAgent()

    # ------------------------------------------------------------------
    # Step 1 — analyse email and persist the opportunity
    # ------------------------------------------------------------------

    def process_email(
        self,
        request: ProcessEmailRequest,
        force_update: bool = False,
    ):
        workflow: WorkflowRun | None = None
        try:
            analysis = self.analyzer.analyze(request.subject, request.body, request.attachment_text)
            decision = self.classifier.classify(analysis.classification, analysis.confidence, analysis.reason)

            # Parse the deadline text into a real datetime
            registration_deadline = None
            if analysis.deadline_text:
                registration_deadline = parse_deadline(analysis.deadline_text)
                if registration_deadline is None:
                    logger.debug("Could not parse deadline from: %r", analysis.deadline_text)

            # F10: No deadline found — notify PO immediately
            if not analysis.deadline_text and not registration_deadline:
                try:
                    from app.services.gmail_test import GmailTestAdapter
                    settings = get_settings()
                    if not settings.dry_run:
                        no_deadline_body = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<style>
  body {{ font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1a1a2e; }}
  .card {{ background: #ffffff; border-radius: 10px; max-width: 600px; margin: 0 auto; box-shadow: 0 2px 12px rgba(0,0,0,0.10); overflow: hidden; }}
  .header {{ background: linear-gradient(135deg, #6c3483 0%, #9b59b6 100%); padding: 28px 32px; color: #fff; }}
  .header h1 {{ margin: 0 0 6px; font-size: 20px; font-weight: 700; }}
  .header p {{ margin: 0; font-size: 13px; opacity: 0.85; }}
  .body {{ padding: 28px 32px; }}
  .body p {{ margin: 0 0 16px; font-size: 14px; line-height: 1.6; color: #444; }}
  table.info {{ width: 100%; border-collapse: collapse; margin: 16px 0 24px; }}
  table.info td {{ padding: 9px 12px; font-size: 14px; border-bottom: 1px solid #eef0f4; }}
  table.info td.label {{ color: #6b7280; font-weight: 600; width: 36%; white-space: nowrap; }}
  table.info td.value {{ color: #1a1a2e; font-weight: 500; }}
  .alert-box {{ background: #fdf2f8; border-left: 4px solid #9b59b6; border-radius: 6px; padding: 14px 18px; margin: 0 0 24px; font-size: 14px; color: #6c3483; }}
  .action-box {{ background: #eaf6ff; border-left: 4px solid #2e86de; border-radius: 6px; padding: 14px 18px; margin: 0 0 24px; font-size: 14px; color: #1F4E79; }}
  .footer {{ background: #f8fafc; border-top: 1px solid #eef0f4; padding: 16px 32px; font-size: 12px; color: #9ca3af; text-align: center; }}
</style>
</head>
<body>
<div class="card">
  <div class="header">
    <h1>📅 Deadline Not Found</h1>
    <p>Action required — please provide the registration deadline</p>
  </div>
  <div class="body">
    <p>Dear Co-ordinator,</p>
    <table class="info">
      <tr><td class="label">Company</td><td class="value">{analysis.company_name}</td></tr>
      <tr><td class="label">Role</td><td class="value">{analysis.job_role or 'Not specified'}</td></tr>
    </table>
    <div class="alert-box">⚠️ A placement notice was received for this company, but <strong>no registration deadline</strong> could be found in the email.</div>
    <div class="action-box">📬 Please reply to this email with the correct deadline so the system can schedule student notifications and generate the Excel report on time.</div>
    <p style="color:#888; font-size:13px;">This notification was sent automatically by the Placement AI system.</p>
  </div>
  <div class="footer">
    Sent automatically by the Placement AI System &mdash; {settings.gmail_account}
  </div>
</div>
</body>
</html>"""
                        GmailTestAdapter().send_message(
                            settings.po_email,
                            f"[Placement] Could not find deadline — {analysis.company_name}",
                            f"A placement notice for {analysis.company_name} ({analysis.job_role}) was received but no registration deadline could be found. Please reply with the correct deadline.",
                            html_body=no_deadline_body,
                        )
                        logger.info("F10: No deadline found — notified PO for %s", analysis.company_name)
                    else:
                        logger.info("[dry_run] Would notify PO: no deadline found for %s", analysis.company_name)
                except Exception as exc:
                    logger.warning("F10: Failed to notify PO about missing deadline: %s", exc)

            additional_information = None
            if analysis.deadline_text:
                additional_information = f"Deadline: {analysis.deadline_text}"

            payload = OpportunityCreate(
                email_message_id=request.message_id,
                company_name=analysis.company_name,
                job_role=analysis.job_role,
                mandatory_status=decision.classification,
                classification_confidence=decision.confidence,
                classification_reason=decision.reason,
                eligibility=analysis.eligibility,
                salary_package=analysis.salary_package,
                registration_deadline=registration_deadline,
                test_details=analysis.test_details,
                interview_details=analysis.interview_details,
                additional_information=additional_information,
                source_email_subject=request.subject,
                source_email_body=request.body,
                required_student_fields=getattr(analysis, "required_student_fields", []) or [],
            )
            opportunity = self.opportunities.create(payload, force_update=force_update)
            if opportunity is None:
                raise RuntimeError(
                    f"Failed to create or retrieve opportunity for message_id={request.message_id}"
                )
            workflow = self.opportunities.create_workflow(opportunity.id)
            workflow.current_state = "ANALYZED"
            workflow.status = "RUNNING"
            workflow.current_agent = "PlacementEmailAnalysisAgent"
            workflow.workflow_data = {
                "checkpoint": "analyzed",
                "classification": decision.classification,
                "analyzed_classification": analysis.classification,
                "confidence": str(decision.confidence),
                "reason": decision.reason,
                "deadline_parsed": str(registration_deadline) if registration_deadline else None,
            }
            self.db.commit()
            return opportunity, workflow

        except Exception as exc:
            if workflow:
                self._fail_workflow(workflow, str(exc))
            raise

    # ------------------------------------------------------------------
    # Step 2 — evaluate eligibility against all students
    # ------------------------------------------------------------------

    def evaluate_eligibility(self, opportunity_id: int):
        opportunity = self.opportunities.get(opportunity_id)
        if opportunity is None:
            raise ValueError("Opportunity not found")

        workflow = (
            self.db.query(WorkflowRun)
            .filter_by(opportunity_id=opportunity_id)
            .order_by(WorkflowRun.id.desc())
            .first()
        )

        try:
            rules = OpportunityCreate.model_validate({
                "email_message_id": opportunity.email_message_id,
                "company_name": opportunity.company_name,
                "job_role": opportunity.job_role,
                "eligibility": {
                    "departments": opportunity.eligible_branches or [],
                    "minimum_cgpa": opportunity.minimum_cgpa,
                    "maximum_backlogs": opportunity.maximum_backlogs,
                    "minimum_10th_percentage": opportunity.minimum_10th_percentage,
                    "minimum_12th_percentage": opportunity.minimum_12th_percentage,
                    "minimum_diploma_percentage": opportunity.minimum_diploma_percentage,
                    "batch": opportunity.required_batch,
                    "degree": opportunity.required_degree,
                },
            }).eligibility

            if workflow:
                workflow.current_state = "ELIGIBILITY_PROCESSING"
                workflow.current_agent = "EligibilityEngine"
                self.db.commit()

            results = EligibilityRepository(self.db).evaluate(opportunity, rules)

            opportunity.status = "ACTIVE"
            if workflow:
                eligible_count = sum(item.eligible for item in results)
                workflow.current_state = "ELIGIBILITY_COMPLETED"
                workflow.status = "RUNNING"
                workflow.workflow_data = {
                    "checkpoint": "eligibility_completed",
                    "eligible_count": eligible_count,
                    "total_evaluated": len(results),
                }
            self.db.commit()
            return results

        except Exception as exc:
            if workflow:
                self._fail_workflow(workflow, str(exc))
            raise

    # ------------------------------------------------------------------
    # Step 3 — mark the whole workflow COMPLETED (called by email_workflow)
    # ------------------------------------------------------------------

    def complete_workflow(self, workflow: WorkflowRun, summary: dict | None = None) -> None:
        workflow.current_state = "COMPLETED"
        workflow.status = "COMPLETED"
        workflow.current_agent = None
        workflow.completed_at = datetime.now(UTC).replace(tzinfo=None)
        if summary:
            existing = workflow.workflow_data or {}
            workflow.workflow_data = {**existing, **summary, "checkpoint": "completed"}
        self.db.commit()

    # ------------------------------------------------------------------
    # Internal helpers
    # ------------------------------------------------------------------

    def _fail_workflow(self, workflow: WorkflowRun, error_message: str) -> None:
        try:
            workflow.status = "FAILED"
            workflow.current_state = "FAILED"
            workflow.error_message = error_message[:1000]
            workflow.completed_at = datetime.now(UTC).replace(tzinfo=None)
            self.db.commit()
        except Exception:
            pass  # best-effort — don't mask the original exception
