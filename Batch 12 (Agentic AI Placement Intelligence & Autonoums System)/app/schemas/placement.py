from datetime import datetime
from decimal import Decimal
from typing import Any, Literal

from pydantic import BaseModel, ConfigDict, Field


class EligibilityRules(BaseModel):
    departments: list[str] = Field(default_factory=list)
    minimum_cgpa: Decimal | None = Field(default=None, ge=0, le=10)
    maximum_backlogs: int | None = Field(default=None, ge=0)
    minimum_10th_percentage: Decimal | None = Field(default=None, ge=0, le=100)
    minimum_12th_percentage: Decimal | None = Field(default=None, ge=0, le=100)
    minimum_diploma_percentage: Decimal | None = Field(default=None, ge=0, le=100)
    batch: str | None = None
    degree: str | None = None


class OpportunityCreate(BaseModel):
    email_message_id: str
    thread_id: str | None = None
    company_name: str
    job_role: str | None = None
    job_description: str | None = None
    salary_package: str | None = None
    location: str | None = None
    job_type: str | None = None
    application_link: str | None = None
    registration_deadline: datetime | None = None
    mandatory_status: Literal["MANDATORY", "OPTIONAL"] = "OPTIONAL"
    classification_confidence: Decimal | None = None
    classification_reason: str | None = None
    eligibility: EligibilityRules = Field(default_factory=EligibilityRules)
    required_skills: list[str] = Field(default_factory=list)
    required_student_fields: list[str] = Field(default_factory=list)
    required_documents: list[str] = Field(default_factory=list)
    test_details: str | None = None
    interview_details: str | None = None
    number_of_openings: int | None = None
    additional_information: str | None = None
    source_email_subject: str | None = None
    source_email_body: str | None = None


class StudentResult(BaseModel):
    model_config = ConfigDict(from_attributes=True)

    student_id: int
    usn: str
    name: str
    email: str | None
    dept: str | None
    batch: str | int | None   # DB stores int (e.g. 2027), accept both
    cgpa: Decimal | None
    backlogs: int
    eligible: bool
    reasons: list[str]


class OpportunityResponse(BaseModel):
    model_config = ConfigDict(from_attributes=True)

    id: int
    company_name: str
    job_role: str | None
    mandatory_status: str
    status: str
    registration_deadline: datetime | None
    application_link: str | None


class WorkflowResponse(BaseModel):
    model_config = ConfigDict(from_attributes=True)

    id: int
    opportunity_id: int | None
    current_state: str
    status: str
    current_agent: str | None
    retry_count: int
    error_message: str | None


class ProcessEmailRequest(BaseModel):
    message_id: str
    subject: str = ""
    body: str = ""
    sender: str
    recipient: str = ""
    attachment_text: str = ""
    attachment_names: list[str] = Field(default_factory=list)
    received_at: datetime | None = None


class HealthResponse(BaseModel):
    status: str
    database: str
    dry_run: bool
