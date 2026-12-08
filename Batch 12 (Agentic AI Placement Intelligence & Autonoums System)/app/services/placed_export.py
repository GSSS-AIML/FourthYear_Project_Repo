"""
PlacedStudentsExcelExporter
────────────────────────────
Builds the official "Placed Students" Excel in the standard college format:

  ┌──────┬────────────────────┬──────────────┬────────────────────────┬──────────────┬─────────┐
  │ SL   │ STUDENT NAME       │ USN          │ NAME OF THE            │ CTC          │ PHOTO   │
  │ NO   │                    │              │ COMPANY PLACED         │              │         │
  └──────┴────────────────────┴──────────────┴────────────────────────┴──────────────┴─────────┘

Photos are loaded from  <PHOTOS_DIR>/<USN>.jpg  (or .png, .jpeg).
Rows alternate white / light-gray fill.  Header row is maroon (#722F37).
"""

from __future__ import annotations

import logging
from io import BytesIO
from pathlib import Path

from openpyxl import Workbook
from openpyxl.drawing.image import Image as XLImage
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter

logger = logging.getLogger(__name__)

# Maroon / dark-red header colour matching the sample image
HEADER_COLOR = "722F37"
ALT_ROW_COLOR = "F2F2F2"

# Column widths (in character units)
COL_WIDTHS = {
    "A": 8,   # SL NO
    "B": 28,  # STUDENT NAME
    "C": 16,  # USN
    "D": 30,  # COMPANY
    "E": 14,  # CTC
    "F": 14,  # PHOTO
}

# Row height for data rows (pixels are approximate; openpyxl uses points)
DATA_ROW_HEIGHT = 72   # points ≈ 96 px

# Photo cell dimensions (must stay inside the row/column)
PHOTO_WIDTH_PX  = 70
PHOTO_HEIGHT_PX = 70


def build_placed_excel(
    students: list[dict],  # dicts with keys: sl, name, usn, company, ctc
    sheet_title: str = "Placed Students",
    photos_dir: str | Path = "photos",
) -> bytes:
    """
    Build and return the placed-students Excel as raw bytes.

    ``students`` is a list of dicts:
        sl       (int)  serial number
        name     (str)  student's full name
        usn      (str)  university seat number — used to find the photo
        company  (str)  company name
        ctc      (str)  CTC / package string (e.g. "17.5 LPA")
    """
    photos_root = Path(photos_dir)
    wb = Workbook()
    ws = wb.active
    ws.title = sheet_title[:31]

    # ── Title row ─────────────────────────────────────────────────────────────
    ws.merge_cells("A1:F1")
    title_cell = ws["A1"]
    title_cell.value = f"PLACEMENT STATISTIC — {sheet_title.upper()}"
    title_cell.font = Font(bold=True, size=14, color="FFFFFF")
    title_cell.fill = PatternFill("solid", fgColor=HEADER_COLOR)
    title_cell.alignment = Alignment(horizontal="center", vertical="center")
    ws.row_dimensions[1].height = 30

    # ── Header row ────────────────────────────────────────────────────────────
    headers = ["SL\nNO", "STUDENT NAME", "USN", "NAME OF THE\nCOMPANY PLACED", "CTC", "PHOTO"]
    header_fill = PatternFill("solid", fgColor=HEADER_COLOR)
    header_font = Font(bold=True, color="FFFFFF", size=11)
    thin = Side(border_style="thin", color="FFFFFF")
    border = Border(left=thin, right=thin, top=thin, bottom=thin)

    for col_idx, header in enumerate(headers, 1):
        cell = ws.cell(row=2, column=col_idx, value=header)
        cell.font = header_font
        cell.fill = header_fill
        cell.alignment = Alignment(
            horizontal="center", vertical="center", wrap_text=True
        )
        cell.border = border
    ws.row_dimensions[2].height = 36

    # ── Column widths ──────────────────────────────────────────────────────────
    for col_letter, width in COL_WIDTHS.items():
        ws.column_dimensions[col_letter].width = width

    # ── Data rows ─────────────────────────────────────────────────────────────
    for idx, student in enumerate(students, 1):
        row_num = idx + 2  # row 1 = title, row 2 = header
        alt_fill = PatternFill("solid", fgColor=ALT_ROW_COLOR) if idx % 2 == 0 else None

        ws.row_dimensions[row_num].height = DATA_ROW_HEIGHT

        values = [
            student.get("sl", idx),
            student.get("name", ""),
            student.get("usn", ""),
            student.get("company", ""),
            student.get("ctc", ""),
            "",  # photo column — image inserted separately
        ]

        data_font = Font(size=10)
        for col_idx, val in enumerate(values, 1):
            cell = ws.cell(row=row_num, column=col_idx, value=val)
            cell.font = data_font
            cell.border = border
            cell.alignment = Alignment(
                horizontal="center" if col_idx in (1, 3, 5) else "left",
                vertical="center",
                wrap_text=True,
            )
            if alt_fill:
                cell.fill = alt_fill

        # ── Embed photo ───────────────────────────────────────────────────────
        usn = student.get("usn", "")
        photo_path = _find_photo(photos_root, usn)
        if photo_path:
            try:
                img = XLImage(str(photo_path))
                img.width  = PHOTO_WIDTH_PX
                img.height = PHOTO_HEIGHT_PX
                # Anchor to cell F<row_num>  (column 6)
                col_letter = get_column_letter(6)
                img.anchor = f"{col_letter}{row_num}"
                ws.add_image(img)
            except Exception as exc:
                logger.warning("Could not embed photo for %s: %s", usn, exc)
        else:
            logger.debug("No photo found for USN %s in %s", usn, photos_root)

    # ── Freeze header rows ─────────────────────────────────────────────────────
    ws.freeze_panes = "A3"

    buf = BytesIO()
    wb.save(buf)
    return buf.getvalue()


def _find_photo(root: Path, usn: str) -> Path | None:
    """Return the first existing photo file for a USN, or None."""
    if not usn:
        return None
    for ext in (".jpg", ".jpeg", ".png", ".JPG", ".JPEG", ".PNG"):
        p = root / f"{usn}{ext}"
        if p.exists():
            return p
    return None
