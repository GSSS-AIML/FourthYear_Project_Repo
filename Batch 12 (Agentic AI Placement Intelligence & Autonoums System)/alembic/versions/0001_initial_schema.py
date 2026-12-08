"""initial schema — placement tables

Revision ID: 0001
Revises: 
Create Date: 2026-09-25

NOTE: The 'student' table is managed by the existing portal and is NOT
      created or altered by this migration.
"""

from alembic import op
import sqlalchemy as sa

revision = "0001"
down_revision = None
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.create_table(
        "placement_opportunity",
        sa.Column("id", sa.Integer(), primary_key=True),
        sa.Column("email_message_id", sa.String(255), nullable=False, unique=True),
        sa.Column("thread_id", sa.String(255)),
        sa.Column("company_name", sa.String(255), nullable=False),
        sa.Column("job_role", sa.String(255), nullable=False),
        sa.Column("job_description", sa.Text()),
        sa.Column("salary_package", sa.String(255)),
        sa.Column("location", sa.String(255)),
        sa.Column("job_type", sa.String(100)),
        sa.Column("application_link", sa.Text()),
        sa.Column("registration_deadline", sa.DateTime()),
        sa.Column("mandatory_status", sa.String(20), nullable=False, server_default="OPTIONAL"),
        sa.Column("classification_confidence", sa.Numeric(5, 4)),
        sa.Column("classification_reason", sa.Text()),
        sa.Column("minimum_cgpa", sa.Numeric(5, 2)),
        sa.Column("maximum_backlogs", sa.Integer()),
        sa.Column("minimum_10th_percentage", sa.Numeric(5, 2)),
        sa.Column("minimum_12th_percentage", sa.Numeric(5, 2)),
        sa.Column("minimum_diploma_percentage", sa.Numeric(5, 2)),
        sa.Column("required_batch", sa.String(50)),
        sa.Column("required_degree", sa.String(255)),
        sa.Column("eligible_branches", sa.JSON()),
        sa.Column("required_skills", sa.JSON()),
        sa.Column("required_student_fields", sa.JSON()),
        sa.Column("required_documents", sa.JSON()),
        sa.Column("test_details", sa.Text()),
        sa.Column("interview_details", sa.Text()),
        sa.Column("number_of_openings", sa.Integer()),
        sa.Column("additional_information", sa.Text()),
        sa.Column("source_email_subject", sa.Text()),
        sa.Column("source_email_body", sa.Text()),
        sa.Column("status", sa.String(30), nullable=False, server_default="RECEIVED"),
        sa.Column("created_at", sa.DateTime(), server_default=sa.func.now()),
        sa.Column("updated_at", sa.DateTime(), server_default=sa.func.now(), onupdate=sa.func.now()),
    )

    op.create_table(
        "eligibility_result",
        sa.Column("id", sa.Integer(), primary_key=True),
        sa.Column("opportunity_id", sa.Integer(), sa.ForeignKey("placement_opportunity.id"), nullable=False),
        sa.Column("student_id", sa.Integer(), sa.ForeignKey("student.id"), nullable=False),
        sa.Column("eligible", sa.Boolean(), nullable=False),
        sa.Column("reason", sa.Text()),
        sa.Column("checked_at", sa.DateTime(), server_default=sa.func.now()),
    )

    op.create_table(
        "workflow_run",
        sa.Column("id", sa.Integer(), primary_key=True),
        sa.Column("opportunity_id", sa.Integer(), sa.ForeignKey("placement_opportunity.id")),
        sa.Column("workflow_type", sa.String(100)),
        sa.Column("current_state", sa.String(40), nullable=False, server_default="RECEIVED"),
        sa.Column("status", sa.String(20), nullable=False, server_default="RUNNING"),
        sa.Column("current_agent", sa.String(100)),
        sa.Column("started_at", sa.DateTime(), server_default=sa.func.now()),
        sa.Column("completed_at", sa.DateTime()),
        sa.Column("error_message", sa.Text()),
        sa.Column("retry_count", sa.Integer(), nullable=False, server_default="0"),
        sa.Column("workflow_data", sa.JSON()),
    )

    op.create_table(
        "student_interest",
        sa.Column("id", sa.Integer(), primary_key=True),
        sa.Column("opportunity_id", sa.Integer(), sa.ForeignKey("placement_opportunity.id"), nullable=False),
        sa.Column("student_id", sa.Integer(), sa.ForeignKey("student.id"), nullable=False),
        sa.Column("status", sa.String(20), nullable=False, server_default="NO_RESPONSE"),
        sa.Column("response_token_hash", sa.String(255)),
        sa.Column("responded_at", sa.DateTime()),
        sa.Column("created_at", sa.DateTime(), server_default=sa.func.now()),
        sa.Column("updated_at", sa.DateTime(), server_default=sa.func.now(), onupdate=sa.func.now()),
    )

    op.create_table(
        "registration",
        sa.Column("id", sa.Integer(), primary_key=True),
        sa.Column("opportunity_id", sa.Integer(), sa.ForeignKey("placement_opportunity.id"), nullable=False),
        sa.Column("student_id", sa.Integer(), sa.ForeignKey("student.id"), nullable=False),
        sa.Column("interest_status", sa.String(20), nullable=False, server_default="INTERESTED"),
        sa.Column("registration_data", sa.JSON()),
        sa.Column("registration_timestamp", sa.DateTime()),
        sa.Column("submission_status", sa.String(20), nullable=False, server_default="NOT_SUBMITTED"),
        sa.Column("submitted_at", sa.DateTime()),
        sa.Column("created_at", sa.DateTime(), server_default=sa.func.now()),
        sa.Column("updated_at", sa.DateTime(), server_default=sa.func.now(), onupdate=sa.func.now()),
    )

    op.create_table(
        "deadline_alert",
        sa.Column("id", sa.Integer(), primary_key=True),
        sa.Column("opportunity_id", sa.Integer(), sa.ForeignKey("placement_opportunity.id"), nullable=False),
        sa.Column("alert_minutes", sa.Integer(), nullable=False),
        sa.Column("sent_at", sa.DateTime()),
        sa.Column("sent", sa.Boolean(), nullable=False, server_default="0"),
        sa.Column("recipient", sa.String(255)),
    )


def downgrade() -> None:
    op.drop_table("deadline_alert")
    op.drop_table("registration")
    op.drop_table("student_interest")
    op.drop_table("workflow_run")
    op.drop_table("eligibility_result")
    op.drop_table("placement_opportunity")
