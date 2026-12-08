from io import BytesIO
from types import SimpleNamespace

from openpyxl import Workbook, load_workbook

from app.services.excel_export import RegistrationExcelExporter


def test_export_preserves_company_headers_and_fills_students():
    workbook = Workbook()
    sheet = workbook.active
    sheet.append(["Candidate Name", "USN", "Email", "Branch", "CGPA", "Phone"])
    template = BytesIO()
    workbook.save(template)
    student = SimpleNamespace(name="A Student", usn="4GW23CI001", email="a@example.com", dept="AIML", cgpa=8.5, mobile="123")
    filename, output = RegistrationExcelExporter().build([student], template.getvalue(), "company_format.xlsx")
    assert filename == "company_format.xlsx"
    result = load_workbook(BytesIO(output), data_only=True).active
    assert [cell.value for cell in result[1]] == ["Candidate Name", "USN", "Email", "Branch", "CGPA", "Phone"]
    assert [cell.value for cell in result[2]] == ["A Student", "4GW23CI001", "a@example.com", "AIML", 8.5, "123"]


def test_export_fills_database_template_headers():
    workbook = Workbook()
    sheet = workbook.active
    sheet.append(["Sl.No.", "Full Name", "USN", "Branch", "Mobile No.", " Email id ", "10th /SSLC % ", "Diploma  %   ", "12th /PUC  %  ", "BE Agg (CGPA)", "Resume link ( PDF link should be STRICTLY publicly accessible )"])
    template = BytesIO()
    workbook.save(template)
    student = SimpleNamespace(
        name="A Student",
        usn="4GW23CI001",
        email="a@example.com",
        dept="AIML",
        cgpa=8.5,
        mobile="123",
        tenth_percentage=91,
        twelfth_percentage=88,
        diploma_percentage=None,
        resume="https://example.com/resume.pdf",
    )

    _, output = RegistrationExcelExporter().build([student], template.getvalue(), "Database template.xlsx")

    row = [cell.value for cell in load_workbook(BytesIO(output), data_only=True).active[2]]
    assert row[:11] == [1, "A Student", "4GW23CI001", "AIML", "123", "a@example.com", 91, None, 88, 8.5, "https://example.com/resume.pdf"]
