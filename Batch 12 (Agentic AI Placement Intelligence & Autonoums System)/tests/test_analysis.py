from decimal import Decimal
from types import SimpleNamespace

import httpx

from app.services.analysis import PlacementEmailAnalysisAgent


def test_optional_notice_extracts_deterministic_rules():
    result = PlacementEmailAnalysisAgent(settings=SimpleNamespace(llm_model=None)).analyze(
        "ABC Technologies placement",
        "Company: ABC Technologies\nRole: Software Engineer\n"
        "Branches: CSE, ISE, AIML\nCGPA: >= 7.0\nBatch: 2027\n"
        "No active backlogs\nParticipation is optional.",
    )
    assert result.classification == "OPTIONAL"
    assert result.eligibility.departments == ["CSE", "ISE", "AIML"]
    assert result.eligibility.minimum_cgpa == Decimal("7.0")
    assert result.eligibility.maximum_backlogs == 0
    assert result.eligibility.batch == "2027"


def test_notice_without_mandatory_defaults_to_optional():
    result = PlacementEmailAnalysisAgent(settings=SimpleNamespace(llm_model=None)).analyze("Placement update", "Please find the notice attached.")
    assert result.classification == "OPTIONAL"
    assert result.confidence >= Decimal("0.7")


def test_mandatory_subject_classifies_as_mandatory():
    result = PlacementEmailAnalysisAgent(settings=SimpleNamespace(llm_model=None)).analyze(
        "Mandatory placement drive - ABC Technologies",
        "Company: ABC Technologies\nRole: Software Engineer\nBranches: CSE\nCGPA: 7.0",
    )
    assert result.classification == "MANDATORY"


def test_mandatory_body_classifies_as_mandatory():
    result = PlacementEmailAnalysisAgent(settings=SimpleNamespace(llm_model=None)).analyze(
        "Placement drive - ABC Technologies",
        "Company: ABC Technologies\nRole: Software Engineer\nAll eligible students must attend.",
    )
    assert result.classification == "MANDATORY"


def test_llm_extracts_rules_from_natural_language_email():
    response = {
        "response": """{
            "company_name": "HSBC Technology",
            "job_role": "Trainee Software Engineer",
            "classification": "MANDATORY",
            "confidence": 0.96,
            "reason": "The notice provides a campus hiring schedule and states the eligibility requirements.",
            "departments": ["Computer Science", "IT", "AI ML", "AI DS"],
            "minimum_cgpa": 8.0,
            "maximum_backlogs": 0,
            "batch": "2027",
            "degree": "B.E./B.Tech",
            "salary_package": "INR 14,94,123 per annum plus INR 1,40,000 variable pay",
            "deadline_text": "Pre Placement Talk 17-Sep; interviews 29-Sep"
        }"""
    }

    def handler(request):
        return httpx.Response(200, json=response)

    settings = SimpleNamespace(
        llm_model="qwen2.5:latest",
        llm_api_key=None,
        ollama_base_url="http://ollama.test",
        llm_timeout_seconds=2.0,
    )
    client = httpx.Client(transport=httpx.MockTransport(handler))
    result = PlacementEmailAnalysisAgent(settings=settings, client=client).analyze(
        "Campus hiring at GSSSIETW",
        "HSBC Technology will be conducting campus hiring for the 2027 batch.\n"
        "Full time hiring for the Trainee Software Engineer role.\n"
        "B.E./B.Tech in Computer Science, IT, AI ML, AI DS only.\n"
        "8.00/10.00 CGPA throughout and no current backlog.",
    )
    client.close()

    assert result.company_name == "HSBC Technology"
    assert result.job_role == "Trainee Software Engineer"
    assert result.classification == "MANDATORY"
    assert result.eligibility.departments == ["Computer Science", "IT", "AI ML", "AI DS"]
    assert result.eligibility.minimum_cgpa == Decimal("8.0")
    assert result.eligibility.maximum_backlogs == 0
    assert result.eligibility.batch == "2027"


def test_narrative_hiring_notice_extracts_context_without_labels():
    result = PlacementEmailAnalysisAgent(settings=SimpleNamespace(llm_model=None)).analyze(
        "Super Dream Offer",
        "HSBC Technology will be conducting Campus hiring for 2027 Batch. "
        "Full Time hiring of the 2027 pass out batch in Engineering for our "
        "Trainee Software Engineer role. B.E./ B. Tech from Computer Science, "
        "IT, AI ML, AI DS Branches of Engineering only. 80% or 8.00/10.00 "
        "CGPA throughout. Applicants should not have any current backlog during "
        "hiring / on-boarding process. Job Location: Pune / Hyderabad.",
    )
    assert result.company_name == "HSBC Technology"
    assert result.job_role == "Trainee Software Engineer"
    assert result.eligibility.departments == ["CSE", "ISE", "AIML", "AIDS"]
    assert result.eligibility.minimum_cgpa == Decimal("8.00")
    assert result.eligibility.maximum_backlogs == 0
    assert result.eligibility.batch == "2027"


def test_forwarded_history_does_not_override_current_notice():
    result = PlacementEmailAnalysisAgent(settings=SimpleNamespace(llm_model=None)).analyze(
        "Dream offer",
        "HSBC Technology will be conducting campus hiring for 2027 Batch for our Trainee Software Engineer role.\n"
        "---------- Forwarded message\n"
        "Dover India\nJob Title: Associate Software Engineer",
    )
    assert result.company_name == "HSBC Technology"
    assert result.job_role == "Trainee Software Engineer"


def test_throughout_percentage_rule_applies_to_academic_records():
    result = PlacementEmailAnalysisAgent(settings=SimpleNamespace(llm_model=None)).analyze(
        "Campus hiring",
        "HSBC Technology will be conducting campus hiring for 2027 Batch for our Trainee Software Engineer role. "
        "80% or 8.00/10.00 CGPA throughout (10th/12th/Diploma/BE). No current backlog.",
    )
    assert result.eligibility.minimum_cgpa == Decimal("8.00")
    assert result.eligibility.minimum_10th_percentage == Decimal("80")
    assert result.eligibility.minimum_12th_percentage == Decimal("80")
    assert result.eligibility.minimum_diploma_percentage == Decimal("80")


def test_llm_placeholder_role_uses_narrative_fallback():
    response = {"response": '{"company_name":"Applied Materials","job_role":"Not explicitly mentioned","classification":"OPTIONAL","confidence":0.7,"reason":"Mandatory was not mentioned"}'}

    def handler(request):
        return httpx.Response(200, json=response)

    settings = SimpleNamespace(llm_model="test", llm_api_key=None, ollama_base_url="http://ollama.test", llm_timeout_seconds=2.0)
    client = httpx.Client(transport=httpx.MockTransport(handler))
    result = PlacementEmailAnalysisAgent(settings=settings, client=client).analyze(
        "Applied Materials hiring",
        "Applied Materials will be conducting campus hiring for our Graduate Engineer role.",
    )
    client.close()
    assert result.job_role == "Graduate Engineer"
    assert result.classification == "OPTIONAL"


def test_coupa_notice_extracts_slash_branches_and_combined_percentages():
    result = PlacementEmailAnalysisAgent(settings=SimpleNamespace(llm_model=None)).analyze(
        "Campus Hiring - Coupa Software | 2027 Batch | 20 LPA",
        "---------- Forwarded message ---------\n"
        "Coupa Software will be conducting Campus Hiring for the 2027 Batch students.\n"
        "Branches: B.E - CSE / ISE / ECE / CSE (AI & ML) / AI & DS\n"
        "10th & 12th: Minimum 70%\n"
        "B.E: Minimum 7 CGPA\n"
        "Backlogs: No active backlogs\n"
        "Please share the database of eligible and interested students.",
    )
    assert result.company_name == "Coupa Software"
    assert result.eligibility.departments == ["CSE", "ISE", "ECE", "AIML", "AIDS"]
    assert result.eligibility.minimum_cgpa == Decimal("7")
    assert result.eligibility.minimum_10th_percentage == Decimal("70")
    assert result.eligibility.minimum_12th_percentage == Decimal("70")
    assert result.eligibility.maximum_backlogs == 0


def test_forwarded_notice_uses_content_after_empty_wrapper():
    result = PlacementEmailAnalysisAgent(settings=SimpleNamespace(llm_model=None)).analyze(
        "Fwd: Campus Hiring Opportunity",
        "---------- Forwarded message ---------\n"
        "From: Placement Office <placement.office.gsss@gmail.com>\n"
        "Subject: Campus Hiring Opportunity\n\n"
        "Dear Team,\n\nApplied Materials will be conducting campus hiring for 2027 batch students.\n"
        "Eligible Branches: CS / CS(AIML) / AI&DS\n"
        "Role: IT Solutions Management\n"
        "Eligibility: Minimum 8 CGPA in UG, 70% in 10th & 12th, and no current backlogs.",
    )
    assert result.company_name == "Applied Materials"
    assert result.job_role == "IT Solutions Management"
    assert result.eligibility.minimum_cgpa == Decimal("8")
    assert result.eligibility.minimum_10th_percentage == Decimal("70")
    assert result.eligibility.minimum_12th_percentage == Decimal("70")
    assert result.eligibility.maximum_backlogs == 0
