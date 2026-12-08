from decimal import Decimal

from app.repositories.eligibility import EligibilityRepository


def test_rule_model_rejects_out_of_range_cgpa():
    from pydantic import ValidationError
    from app.schemas.placement import EligibilityRules

    try:
        EligibilityRules(minimum_cgpa=Decimal("11.0"))
    except ValidationError:
        return
    raise AssertionError("CGPA above 10 must be rejected")


def test_department_aliases_match_database_values():
    assert EligibilityRepository._canonical_departments("CSE(AI&ML)") == {"AIML"}
    assert EligibilityRepository._canonical_departments("AI DS") == {"AIDS"}
    assert EligibilityRepository._canonical_departments("Computer Science") == {"CSE"}
