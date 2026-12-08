from datetime import datetime
from decimal import Decimal
from typing import Any

from sqlalchemy import Boolean, DateTime, ForeignKey, Integer, JSON, Numeric, SmallInteger, String, Text, func
from sqlalchemy.orm import Mapped, mapped_column, relationship

from app.core.database import Base


class Student(Base):
    __tablename__ = "student"

    id: Mapped[int] = mapped_column(Integer, primary_key=True)
    usn: Mapped[str] = mapped_column(String(10))
    name: Mapped[str] = mapped_column(String(500))
    # Individual name columns (exist directly in DB)
    first_name: Mapped[str | None] = mapped_column("FirstName", Text)
    middle_name: Mapped[str | None] = mapped_column("MiddleName", Text)
    last_name: Mapped[str | None] = mapped_column("LastName", Text)
    full_name: Mapped[str | None] = mapped_column("FullName", Text)
    candidate_id: Mapped[str | None] = mapped_column("CandidateId", Text)
    email: Mapped[str | None] = mapped_column(Text)
    mobile: Mapped[str | None] = mapped_column(Text)
    degree: Mapped[str | None] = mapped_column("Degree", Text)
    dept: Mapped[str | None] = mapped_column(Text)
    batch: Mapped[str | None] = mapped_column(Text)
    tenth_percentage: Mapped[Decimal | None] = mapped_column("10thp", Numeric(5, 2))
    twelfth_percentage: Mapped[str | None] = mapped_column("12thp", Text)  # stored as text in DB
    diploma_percentage: Mapped[Decimal | None] = mapped_column("dipper", Numeric(5, 2))
    backlogs: Mapped[int] = mapped_column(Integer, default=0)
    # Placement status (set via Configuration panel)
    is_placed: Mapped[int] = mapped_column(SmallInteger, default=0)
    placed_company: Mapped[str | None] = mapped_column(Text)
    placed_ctc: Mapped[str | None] = mapped_column(String(100))
    resume: Mapped[str | None] = mapped_column("RESUME", Text)
    linkedin: Mapped[str | None] = mapped_column("LinkedInlink", Text)
    cgpa: Mapped[Decimal | None] = mapped_column("CGPA", Numeric(5, 2))
    dob: Mapped[str | None] = mapped_column("DOB", Text)
    gender: Mapped[str | None] = mapped_column("Gender", Text)
    blood_group: Mapped[str | None] = mapped_column("BloodGroup", Text)
    adhaar: Mapped[str | None] = mapped_column("Adhaar", Text)
    dl: Mapped[str | None] = mapped_column("DL", Text)
    passport: Mapped[str | None] = mapped_column("Passport", Text)
    nationality: Mapped[str | None] = mapped_column("Nationality", Text)
    domicile: Mapped[str | None] = mapped_column("Domicile", Text)
    mother_tongue: Mapped[str | None] = mapped_column("MotherTongue", Text)
    religion: Mapped[str | None] = mapped_column("Religion", Text)
    caste: Mapped[str | None] = mapped_column("Caste", Text)
    country_of_birth: Mapped[str | None] = mapped_column("CountryofBirth", Text)
    state_of_birth: Mapped[str | None] = mapped_column("StateofBirth", Text)
    father_name: Mapped[str | None] = mapped_column("FatherName", Text)
    father_occupation: Mapped[str | None] = mapped_column("FatherOccupation", Text)
    father_mobile: Mapped[str | None] = mapped_column("FatherMobile", Text)
    father_email: Mapped[str | None] = mapped_column("FatherEmailId", Text)
    father_income: Mapped[str | None] = mapped_column("FatherIncome", Text)
    mother_name: Mapped[str | None] = mapped_column("MotherName", Text)
    mother_occupation: Mapped[str | None] = mapped_column("MotherOccupation", Text)
    mother_mobile: Mapped[str | None] = mapped_column("MotherMobile", Text)
    mother_email: Mapped[str | None] = mapped_column("MotherEmailId", Text)
    mother_income: Mapped[str | None] = mapped_column("MotherIncome", Text)
    mode_of_admission: Mapped[str | None] = mapped_column("ModeofAdmission", Text)
    admission_category: Mapped[str | None] = mapped_column("AdmissionCategory", Text)
    academic_year: Mapped[str | None] = mapped_column("AcademicYear", Text)
    joining_academic_year: Mapped[str | None] = mapped_column("JoiningAcademicYear", Text)
    city: Mapped[str | None] = mapped_column("City", Text)
    state: Mapped[str | None] = mapped_column("State", Text)
    country: Mapped[str | None] = mapped_column("Country", Text)
    permanent_address: Mapped[str | None] = mapped_column("PermanentAddress", Text)
    college: Mapped[str | None] = mapped_column("College", Text)
    sgpa1: Mapped[str | None] = mapped_column("SGPA1", Text)
    sgpa2: Mapped[str | None] = mapped_column("SGPA2", Text)
    sgpa3: Mapped[str | None] = mapped_column("SGPA3", Text)
    sgpa4: Mapped[str | None] = mapped_column("SGPA4", Text)
    sgpa5: Mapped[str | None] = mapped_column("SGPA5", Text)
    sgpa6: Mapped[str | None] = mapped_column("SGPA6", Text)
    sgpa7: Mapped[str | None] = mapped_column("SGPA7", Text)
    sgpa8: Mapped[str | None] = mapped_column("SGPA8", Text)


class PlacementOpportunity(Base):
    __tablename__ = "placement_opportunity"

    id: Mapped[int] = mapped_column(Integer, primary_key=True)
    email_message_id: Mapped[str] = mapped_column(String(255), unique=True)
    thread_id: Mapped[str | None] = mapped_column(String(255))
    company_name: Mapped[str] = mapped_column(String(255))
    job_role: Mapped[str | None] = mapped_column(String(255))
    job_description: Mapped[str | None] = mapped_column(Text)
    salary_package: Mapped[str | None] = mapped_column(String(255))
    location: Mapped[str | None] = mapped_column(String(255))
    job_type: Mapped[str | None] = mapped_column(String(100))
    application_link: Mapped[str | None] = mapped_column(Text)
    registration_deadline: Mapped[datetime | None] = mapped_column(DateTime)
    mandatory_status: Mapped[str] = mapped_column(String(20), default="OPTIONAL")
    classification_confidence: Mapped[Decimal | None] = mapped_column(Numeric(5, 4))
    classification_reason: Mapped[str | None] = mapped_column(Text)
    minimum_cgpa: Mapped[Decimal | None] = mapped_column(Numeric(5, 2))
    maximum_backlogs: Mapped[int | None] = mapped_column(Integer)
    minimum_10th_percentage: Mapped[Decimal | None] = mapped_column(Numeric(5, 2))
    minimum_12th_percentage: Mapped[Decimal | None] = mapped_column(Numeric(5, 2))
    minimum_diploma_percentage: Mapped[Decimal | None] = mapped_column(Numeric(5, 2))
    required_batch: Mapped[str | None] = mapped_column(String(50))
    required_degree: Mapped[str | None] = mapped_column(String(255))
    eligible_branches: Mapped[list[str] | None] = mapped_column(JSON)
    required_skills: Mapped[list[str] | None] = mapped_column(JSON)
    required_student_fields: Mapped[list[str] | None] = mapped_column(JSON)
    required_documents: Mapped[list[str] | None] = mapped_column(JSON)
    company_excel_template: Mapped[str | None] = mapped_column(String(500))  # path to saved template file
    test_details: Mapped[str | None] = mapped_column(Text)
    interview_details: Mapped[str | None] = mapped_column(Text)
    number_of_openings: Mapped[int | None] = mapped_column(Integer)
    additional_information: Mapped[str | None] = mapped_column(Text)
    source_email_subject: Mapped[str | None] = mapped_column(Text)
    source_email_body: Mapped[str | None] = mapped_column(Text)
    status: Mapped[str] = mapped_column(String(30), default="RECEIVED")
    created_at: Mapped[datetime] = mapped_column(DateTime, server_default=func.now())
    updated_at: Mapped[datetime] = mapped_column(DateTime, server_default=func.now(), onupdate=func.now())


class EligibilityResult(Base):
    __tablename__ = "eligibility_result"

    id: Mapped[int] = mapped_column(Integer, primary_key=True)
    opportunity_id: Mapped[int] = mapped_column(ForeignKey("placement_opportunity.id"))
    student_id: Mapped[int] = mapped_column(ForeignKey("student.id"))
    eligible: Mapped[bool] = mapped_column(Boolean)
    reason: Mapped[str | None] = mapped_column(Text)
    checked_at: Mapped[datetime] = mapped_column(DateTime, server_default=func.now())


class WorkflowRun(Base):
    __tablename__ = "workflow_run"

    id: Mapped[int] = mapped_column(Integer, primary_key=True)
    opportunity_id: Mapped[int | None] = mapped_column(ForeignKey("placement_opportunity.id"))
    workflow_type: Mapped[str | None] = mapped_column(String(100))
    current_state: Mapped[str] = mapped_column(String(40), default="RECEIVED")
    status: Mapped[str] = mapped_column(String(20), default="RUNNING")
    current_agent: Mapped[str | None] = mapped_column(String(100))
    started_at: Mapped[datetime | None] = mapped_column(DateTime, server_default=func.now())
    completed_at: Mapped[datetime | None] = mapped_column(DateTime)
    error_message: Mapped[str | None] = mapped_column(Text)
    retry_count: Mapped[int] = mapped_column(Integer, default=0)
    workflow_data: Mapped[dict[str, Any] | None] = mapped_column(JSON)


class StudentInterest(Base):
    __tablename__ = "student_interest"

    id: Mapped[int] = mapped_column(Integer, primary_key=True)
    opportunity_id: Mapped[int] = mapped_column(ForeignKey("placement_opportunity.id"))
    student_id: Mapped[int] = mapped_column(ForeignKey("student.id"))
    status: Mapped[str] = mapped_column(String(20), default="NO_RESPONSE")
    response_token_hash: Mapped[str | None] = mapped_column(String(255))
    responded_at: Mapped[datetime | None] = mapped_column(DateTime)
    created_at: Mapped[datetime] = mapped_column(DateTime, server_default=func.now())
    updated_at: Mapped[datetime] = mapped_column(DateTime, server_default=func.now(), onupdate=func.now())


class Registration(Base):
    __tablename__ = "registration"

    id: Mapped[int] = mapped_column(Integer, primary_key=True)
    opportunity_id: Mapped[int] = mapped_column(ForeignKey("placement_opportunity.id"))
    student_id: Mapped[int] = mapped_column(ForeignKey("student.id"))
    interest_status: Mapped[str] = mapped_column(String(20), default="INTERESTED")
    registration_data: Mapped[dict[str, Any] | None] = mapped_column(JSON)
    registration_timestamp: Mapped[datetime | None] = mapped_column(DateTime)
    submission_status: Mapped[str] = mapped_column(String(20), default="NOT_SUBMITTED")
    submitted_at: Mapped[datetime | None] = mapped_column(DateTime)
    created_at: Mapped[datetime] = mapped_column(DateTime, server_default=func.now())
    updated_at: Mapped[datetime] = mapped_column(DateTime, server_default=func.now(), onupdate=func.now())


class StudentPlacement(Base):
    """Records which students were placed through which opportunity."""

    __tablename__ = "student_placement"

    id: Mapped[int] = mapped_column(Integer, primary_key=True)
    opportunity_id: Mapped[int] = mapped_column(ForeignKey("placement_opportunity.id"))
    student_id: Mapped[int] = mapped_column(ForeignKey("student.id"))
    usn: Mapped[str] = mapped_column(String(20), default="")


class DeadlineAlert(Base):
    """Tracks which deadline alerts have already been fired to prevent duplicates."""

    __tablename__ = "deadline_alert"

    id: Mapped[int] = mapped_column(Integer, primary_key=True)
    opportunity_id: Mapped[int] = mapped_column(ForeignKey("placement_opportunity.id"))
    # How many minutes before deadline this alert fires (e.g. 1440, 60, 30)
    alert_minutes: Mapped[int] = mapped_column(Integer)
    sent_at: Mapped[datetime | None] = mapped_column(DateTime)
    sent: Mapped[bool] = mapped_column(Boolean, default=False)
    recipient: Mapped[str | None] = mapped_column(String(255))
