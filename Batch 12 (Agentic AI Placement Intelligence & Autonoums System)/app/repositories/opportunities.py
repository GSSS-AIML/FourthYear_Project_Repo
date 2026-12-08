from sqlalchemy import select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from app.models import PlacementOpportunity, WorkflowRun
from app.schemas.placement import EligibilityRules, OpportunityCreate


class OpportunityRepository:
    def __init__(self, db: Session):
        self.db = db

    def get(self, opportunity_id: int) -> PlacementOpportunity | None:
        return self.db.get(PlacementOpportunity, opportunity_id)

    def list(self, limit: int = 100) -> list[PlacementOpportunity]:
        return list(self.db.scalars(select(PlacementOpportunity).order_by(PlacementOpportunity.created_at.desc()).limit(limit)))

    def create(self, payload: OpportunityCreate, force_update: bool = False) -> PlacementOpportunity:
        existing = self.db.scalar(select(PlacementOpportunity).where(
            PlacementOpportunity.email_message_id == payload.email_message_id
        ))
        if existing:
            if force_update:
                for field, value in payload.model_dump(exclude={"email_message_id", "eligibility"}).items():
                    if hasattr(existing, field) and value is not None:
                        setattr(existing, field, value)
                existing.minimum_cgpa = payload.eligibility.minimum_cgpa
                existing.maximum_backlogs = payload.eligibility.maximum_backlogs
                existing.minimum_10th_percentage = payload.eligibility.minimum_10th_percentage
                existing.minimum_12th_percentage = payload.eligibility.minimum_12th_percentage
                existing.minimum_diploma_percentage = payload.eligibility.minimum_diploma_percentage
                existing.required_batch = payload.eligibility.batch
                existing.required_degree = payload.eligibility.degree
                existing.eligible_branches = payload.eligibility.departments
                self.db.commit()
            return existing
        opportunity = PlacementOpportunity(
            email_message_id=payload.email_message_id,
            thread_id=payload.thread_id,
            company_name=payload.company_name,
            job_role=payload.job_role,
            job_description=payload.job_description,
            salary_package=payload.salary_package,
            location=payload.location,
            job_type=payload.job_type,
            application_link=payload.application_link,
            registration_deadline=payload.registration_deadline,
            mandatory_status=payload.mandatory_status,
            classification_confidence=payload.classification_confidence,
            classification_reason=payload.classification_reason,
            minimum_cgpa=payload.eligibility.minimum_cgpa,
            maximum_backlogs=payload.eligibility.maximum_backlogs,
            minimum_10th_percentage=payload.eligibility.minimum_10th_percentage,
            minimum_12th_percentage=payload.eligibility.minimum_12th_percentage,
            minimum_diploma_percentage=payload.eligibility.minimum_diploma_percentage,
            required_batch=payload.eligibility.batch,
            required_degree=payload.eligibility.degree,
            eligible_branches=payload.eligibility.departments,
            required_skills=payload.required_skills,
            required_student_fields=payload.required_student_fields,
            required_documents=payload.required_documents,
            test_details=payload.test_details,
            interview_details=payload.interview_details,
            number_of_openings=payload.number_of_openings,
            additional_information=payload.additional_information,
            source_email_subject=payload.source_email_subject,
            source_email_body=payload.source_email_body,
            status="RECEIVED",
        )
        self.db.add(opportunity)
        try:
            self.db.commit()
        except IntegrityError:
            self.db.rollback()
            # Another process inserted the same message_id concurrently — fetch it
            existing = self.db.scalar(select(PlacementOpportunity).where(
                PlacementOpportunity.email_message_id == payload.email_message_id
            ))
            if existing:
                return existing
            # Still None — re-raise so the caller gets a clear error
            raise
        self.db.refresh(opportunity)
        return opportunity

    def create_workflow(self, opportunity_id: int, workflow_type: str = "PLACEMENT") -> WorkflowRun:
        workflow = WorkflowRun(
            opportunity_id=opportunity_id,
            workflow_type=workflow_type,
            current_state="RECEIVED",
            status="RUNNING",
            workflow_data={"checkpoint": "received"},
        )
        self.db.add(workflow)
        self.db.commit()
        self.db.refresh(workflow)
        return workflow
