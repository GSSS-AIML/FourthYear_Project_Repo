from pathlib import Path
from io import BytesIO


class AttachmentTextExtractor:
    """Extracts text without sending files to an LLM or executing their contents."""

    def extract(self, path: str, mime_type: str | None = None) -> str:
        file_path = Path(path)
        suffix = file_path.suffix.lower()
        if suffix == ".txt":
            return file_path.read_text(encoding="utf-8", errors="replace")
        if suffix == ".pdf":
            from pypdf import PdfReader
            return "\n".join(page.extract_text() or "" for page in PdfReader(file_path).pages)
        if suffix == ".docx":
            from docx import Document
            return "\n".join(paragraph.text for paragraph in Document(file_path).paragraphs)
        if suffix == ".xlsx":
            from openpyxl import load_workbook
            workbook = load_workbook(file_path, read_only=True, data_only=True)
            return "\n".join(" | ".join(str(cell.value or "") for cell in row) for sheet in workbook for row in sheet.iter_rows())
        raise ValueError(f"Unsupported attachment type: {mime_type or suffix}")

    def extract_bytes(self, filename: str, content: bytes, mime_type: str | None = None) -> str:
        suffix = Path(filename).suffix.lower()
        if suffix == ".txt":
            return content.decode("utf-8", errors="replace")
        if suffix == ".pdf":
            from pypdf import PdfReader
            return "\n".join(page.extract_text() or "" for page in PdfReader(BytesIO(content)).pages)
        if suffix == ".docx":
            from docx import Document
            return "\n".join(paragraph.text for paragraph in Document(BytesIO(content)).paragraphs)
        if suffix == ".xlsx":
            from openpyxl import load_workbook
            workbook = load_workbook(BytesIO(content), read_only=True, data_only=True)
            return "\n".join(" | ".join(str(cell.value or "") for cell in row) for sheet in workbook for row in sheet.iter_rows())
        raise ValueError(f"Unsupported attachment type: {mime_type or suffix}")
