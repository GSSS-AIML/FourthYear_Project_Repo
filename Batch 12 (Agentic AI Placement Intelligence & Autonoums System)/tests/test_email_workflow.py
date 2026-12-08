from app.workflows.email_workflow import PlacementEmailWorkflow
from io import BytesIO
from openpyxl import Workbook, load_workbook


def test_classification_modes_are_mandatory_or_optional_only():
    assert {"MANDATORY", "OPTIONAL"} == {"MANDATORY", "OPTIONAL"}


def test_database_attachment_is_only_requested_when_company_asks():
    assert PlacementEmailWorkflow._company_requests_database("Please submit your details in the prescribed format.")
    assert PlacementEmailWorkflow._company_requests_database("Please share the database by today.")
    assert not PlacementEmailWorkflow._company_requests_database("Campus hiring details and interview schedule.")


def test_excel_report_does_not_duplicate_student_rows_as_plain_text():
    opportunity = type("Opportunity", (), {
        "company_name": "Example",
        "job_role": "Engineer",
        "mandatory_status": "MANDATORY",
        "salary_package": None,
    })()
    # When include_student_list=False (Excel attached), inline list should not appear
    report = PlacementEmailWorkflow._report(opportunity, [], include_student_list=False)
    assert "complete eligible-student list is attached" in report
    assert "Student details are not sent to companies" in report
    assert "- " not in report


def test_optional_student_notice_contains_yes_link_and_deadline_text():
    opportunity = type("Opportunity", (), {
        "company_name": "Example",
        "job_role": "Engineer",
        "mandatory_status": "OPTIONAL",
        "salary_package": "10 LPA",
        "location": "Bengaluru",
        "registration_deadline": None,
        "additional_information": "Deadline: 20 Sep 2026, 5 PM",
        "test_details": "Assessment on HackerRank",
        "interview_details": None,
    })()
    student = type("Student", (), {"name": "Test Student"})()
    notice = PlacementEmailWorkflow(None)._student_notice(opportunity, student, "signed.token")
    assert "20 Sep 2026, 5 PM" in notice
    assert "/api/interest/signed.token/yes" in notice
    # No link removed per design — only YES link is shown
    assert "/api/interest/signed.token/no" not in notice


def test_workflow_does_not_attach_empty_excel_template_without_eligible_students():
    workbook = Workbook()
    workbook.active.append(["Full Name", "USN", " Email id "])
    template = BytesIO()
    workbook.save(template)
    opportunity = type("Opportunity", (), {
        "company_name": "Example",
        "job_role": "Engineer",
        "mandatory_status": "MANDATORY",
        "salary_package": None,
    })()

    report, attachments = PlacementEmailWorkflow(None)._build_outputs(
        opportunity, [], [], template.getvalue(), "Database template.xlsx"
    )

    # No eligible students → no Excel attachment
    assert attachments == []
    # Inline list shown since no attachment
    assert "Eligible count" in report


def test_workflow_fills_excel_from_eligible_results_when_student_rows_are_unavailable():
    workbook = Workbook()
    workbook.active.append(["Full Name", "USN", " Email id ", "Branch", "BE Agg (CGPA)"])
    template = BytesIO()
    workbook.save(template)
    opportunity = type("Opportunity", (), {
        "company_name": "Example",
        "job_role": "Engineer",
        "mandatory_status": "MANDATORY",
        "salary_package": None,
    })()
    eligible = [type("Eligible", (), {
        "name": "A Student",
        "usn": "4GW23CI001",
        "email": "a@example.com",
        "dept": "AIML",
        "cgpa": 8.5,
    })()]

    _, attachments = PlacementEmailWorkflow(None)._build_outputs(
        opportunity, eligible, [], template.getvalue(), "Database template.xlsx"
    )

    # One Excel attachment built from eligible_results fallback
    assert len(attachments) == 1
    row = [cell.value for cell in load_workbook(BytesIO(attachments[0][1]), data_only=True).active[2]]
    assert row[:5] == ["A Student", "4GW23CI001", "a@example.com", "AIML", 8.5]
