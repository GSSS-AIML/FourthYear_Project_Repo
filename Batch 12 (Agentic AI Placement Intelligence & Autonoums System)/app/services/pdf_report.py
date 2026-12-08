"""
PDF Report Service.

Generates a placement drive summary PDF using reportlab.
Used when emailing the coordinator a formal report after processing a drive.
"""

from __future__ import annotations

import logging
from datetime import UTC, datetime
from io import BytesIO
from typing import TYPE_CHECKING

if TYPE_CHECKING:
    from app.models import PlacementOpportunity
    from app.schemas.placement import StudentResult

logger = logging.getLogger(__name__)


def build_placement_report_pdf(
    opportunity: "PlacementOpportunity",
    eligible: list["StudentResult"],
) -> bytes:
    """Return a PDF bytes object summarising the placement drive."""
    try:
        from reportlab.lib import colors
        from reportlab.lib.pagesizes import A4
        from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
        from reportlab.lib.units import cm
        from reportlab.platypus import (
            HRFlowable,
            Paragraph,
            SimpleDocTemplate,
            Spacer,
            Table,
            TableStyle,
        )
    except ImportError:
        logger.warning("reportlab not installed — falling back to plain-text PDF placeholder")
        return _plain_text_fallback(opportunity, eligible)

    buf = BytesIO()
    doc = SimpleDocTemplate(
        buf,
        pagesize=A4,
        leftMargin=2 * cm,
        rightMargin=2 * cm,
        topMargin=2 * cm,
        bottomMargin=2 * cm,
        title=f"Placement Report — {opportunity.company_name}",
    )

    styles = getSampleStyleSheet()
    title_style = ParagraphStyle(
        "Title", parent=styles["Title"], fontSize=16, spaceAfter=6
    )
    heading_style = ParagraphStyle(
        "Heading2", parent=styles["Heading2"], fontSize=12, spaceAfter=4
    )
    normal_style = styles["Normal"]

    story = []

    # ── Header ────────────────────────────────────────────────────────
    story.append(Paragraph("Placement Drive Report", title_style))
    story.append(Paragraph(f"Generated: {datetime.now(UTC).strftime('%d %B %Y %H:%M UTC')}", normal_style))
    story.append(HRFlowable(width="100%", thickness=1, color=colors.HexColor("#1F4E79")))
    story.append(Spacer(1, 0.4 * cm))

    # ── Drive details ─────────────────────────────────────────────────
    story.append(Paragraph("Drive Details", heading_style))
    from app.services.deadline_parser import fmt_ist
    deadline_str = fmt_ist(opportunity.registration_deadline) if opportunity.registration_deadline else "Not specified"
    details = [
        ["Company", opportunity.company_name],
        ["Role", opportunity.job_role],
        ["Classification", opportunity.mandatory_status],
        ["Package", opportunity.salary_package or "Not specified"],
        ["Location", opportunity.location or "Not specified"],
        ["Deadline", deadline_str],
        ["Eligible Students", str(len(eligible))],
    ]
    detail_table = Table(details, colWidths=[4 * cm, 13 * cm])
    detail_table.setStyle(
        TableStyle([
            ("BACKGROUND", (0, 0), (0, -1), colors.HexColor("#EBF3FB")),
            ("FONTNAME", (0, 0), (0, -1), "Helvetica-Bold"),
            ("GRID", (0, 0), (-1, -1), 0.5, colors.grey),
            ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
            ("LEFTPADDING", (0, 0), (-1, -1), 6),
            ("RIGHTPADDING", (0, 0), (-1, -1), 6),
            ("TOPPADDING", (0, 0), (-1, -1), 4),
            ("BOTTOMPADDING", (0, 0), (-1, -1), 4),
        ])
    )
    story.append(detail_table)
    story.append(Spacer(1, 0.6 * cm))

    # ── Eligibility criteria ──────────────────────────────────────────
    story.append(Paragraph("Eligibility Criteria", heading_style))
    criteria = []
    if opportunity.minimum_cgpa:
        criteria.append(["Minimum CGPA", str(opportunity.minimum_cgpa)])
    if opportunity.maximum_backlogs is not None:
        criteria.append(["Max Backlogs", str(opportunity.maximum_backlogs)])
    if opportunity.minimum_10th_percentage:
        criteria.append(["Min 10th %", f"{opportunity.minimum_10th_percentage}%"])
    if opportunity.minimum_12th_percentage:
        criteria.append(["Min 12th %", f"{opportunity.minimum_12th_percentage}%"])
    if opportunity.eligible_branches:
        criteria.append(["Branches", ", ".join(opportunity.eligible_branches)])
    if opportunity.required_batch:
        criteria.append(["Batch", opportunity.required_batch])
    if not criteria:
        criteria.append(["Criteria", "Open to all eligible students"])
    crit_table = Table(criteria, colWidths=[4 * cm, 13 * cm])
    crit_table.setStyle(
        TableStyle([
            ("BACKGROUND", (0, 0), (0, -1), colors.HexColor("#EBF3FB")),
            ("FONTNAME", (0, 0), (0, -1), "Helvetica-Bold"),
            ("GRID", (0, 0), (-1, -1), 0.5, colors.grey),
            ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
            ("LEFTPADDING", (0, 0), (-1, -1), 6),
            ("RIGHTPADDING", (0, 0), (-1, -1), 6),
            ("TOPPADDING", (0, 0), (-1, -1), 4),
            ("BOTTOMPADDING", (0, 0), (-1, -1), 4),
        ])
    )
    story.append(crit_table)
    story.append(Spacer(1, 0.6 * cm))

    # ── Eligible student list ─────────────────────────────────────────
    story.append(Paragraph(f"Eligible Students ({len(eligible)})", heading_style))
    if eligible:
        col_headers = ["#", "Name", "USN", "Dept", "CGPA", "Backlogs"]
        table_data = [col_headers] + [
            [
                str(i),
                s.name,
                s.usn,
                s.dept or "",
                str(s.cgpa) if s.cgpa else "",
                str(s.backlogs),
            ]
            for i, s in enumerate(eligible, 1)
        ]
        col_widths = [1 * cm, 5.5 * cm, 3 * cm, 3 * cm, 2 * cm, 2.5 * cm]
        student_table = Table(table_data, colWidths=col_widths, repeatRows=1)
        student_table.setStyle(
            TableStyle([
                ("BACKGROUND", (0, 0), (-1, 0), colors.HexColor("#1F4E79")),
                ("TEXTCOLOR", (0, 0), (-1, 0), colors.white),
                ("FONTNAME", (0, 0), (-1, 0), "Helvetica-Bold"),
                ("GRID", (0, 0), (-1, -1), 0.5, colors.grey),
                ("ROWBACKGROUNDS", (0, 1), (-1, -1), [colors.white, colors.HexColor("#EBF3FB")]),
                ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
                ("LEFTPADDING", (0, 0), (-1, -1), 4),
                ("RIGHTPADDING", (0, 0), (-1, -1), 4),
                ("TOPPADDING", (0, 0), (-1, -1), 3),
                ("BOTTOMPADDING", (0, 0), (-1, -1), 3),
            ])
        )
        story.append(student_table)
    else:
        story.append(Paragraph("No eligible students found.", normal_style))

    story.append(Spacer(1, 0.8 * cm))
    story.append(HRFlowable(width="100%", thickness=0.5, color=colors.grey))
    from app.core.config import get_settings
    inbox = get_settings().gmail_account
    story.append(Paragraph(
        f"Generated by Placement AI System — {inbox}",
        ParagraphStyle("Footer", parent=normal_style, fontSize=8, textColor=colors.grey),
    ))

    doc.build(story)
    return buf.getvalue()


def _plain_text_fallback(opportunity, eligible: list) -> bytes:
    """Minimal fallback when reportlab is not installed."""
    lines = [
        b"Placement Drive Report\n",
        f"Company: {opportunity.company_name}\n".encode(),
        f"Role: {opportunity.job_role}\n".encode(),
        f"Classification: {opportunity.mandatory_status}\n".encode(),
        f"Eligible: {len(eligible)}\n".encode(),
    ]
    return b"".join(lines)
