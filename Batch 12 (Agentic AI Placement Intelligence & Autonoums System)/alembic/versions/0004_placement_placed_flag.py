"""Add placed flag to student_placement

Revision ID: 0004
Revises: 0003
Create Date: 2026-11-24
"""
from alembic import op
import sqlalchemy as sa

revision = '0004'
down_revision = '0003'
branch_labels = None
depends_on = None


def upgrade() -> None:
    # Add placed column (1=placed, 0=unplaced); default 1 so existing rows stay marked placed
    op.add_column(
        'student_placement',
        sa.Column('placed', sa.SmallInteger(), nullable=False, server_default='1')
    )


def downgrade() -> None:
    op.drop_column('student_placement', 'placed')
