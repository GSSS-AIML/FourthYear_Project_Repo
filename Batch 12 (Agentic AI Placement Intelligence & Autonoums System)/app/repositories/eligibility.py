import re
from decimal import Decimal

from sqlalchemy import delete, select
from sqlalchemy.orm import Session

from app.models import EligibilityResult, PlacementOpportunity, Student
from app.schemas.placement import EligibilityRules, StudentResult


class EligibilityRepository:
    """Deterministic, allowlisted access to the existing student table."""

    def __init__(self, db: Session):
        self.db = db

    def evaluate(self, opportunity: PlacementOpportunity, rules: EligibilityRules) -> list[StudentResult]:
        statement = select(Student)
        if rules.departments:
            normalized_departments = [department.strip().upper() for department in rules.departments]
        else:
            normalized_departments = []
        students = self.db.scalars(statement).all()
        results: list[StudentResult] = []

        self.db.execute(delete(EligibilityResult).where(EligibilityResult.opportunity_id == opportunity.id))
        for student in students:
            reasons: list[str] = []
            eligible = True
            student_departments = self._canonical_departments(student.dept)
            if normalized_departments:
                if student.dept is None:
                    eligible = False
                    reasons.append("Department unknown")
                else:
                    required_departments = {
                        canonical for department in normalized_departments
                        for canonical in self._canonical_departments(department)
                    }
                    if student_departments.intersection(required_departments):
                        reasons.append(f"Department matches {student.dept}")
                    else:
                        eligible = False
                        reasons.append(f"Department {student.dept} is not eligible")
            if rules.minimum_cgpa is not None:
                # CGPA is on a 10-point scale. Guard: if rule > 10, it was parsed wrong
                min_cgpa = rules.minimum_cgpa if rules.minimum_cgpa <= 10 else rules.minimum_cgpa / Decimal("10")
                if student.cgpa is None:
                    reasons.append("CGPA not on record — criterion skipped")
                elif student.cgpa >= min_cgpa:
                    reasons.append(f"CGPA {student.cgpa} >= {min_cgpa}")
                else:
                    eligible = False
                    reasons.append(f"CGPA {student.cgpa} is below {min_cgpa}")
            if rules.maximum_backlogs is not None:
                if student.backlogs is None:
                    reasons.append("Backlogs not on record — criterion skipped")
                elif student.backlogs <= rules.maximum_backlogs:
                    reasons.append(f"Backlogs {student.backlogs} <= {rules.maximum_backlogs}")
                else:
                    eligible = False
                    reasons.append(f"Backlogs {student.backlogs} exceed {rules.maximum_backlogs}")
            if rules.batch is not None:
                student_batch = str(student.batch).strip().casefold() if student.batch is not None else ""
                rules_batch = str(rules.batch).strip().casefold()
                if student_batch == rules_batch:
                    reasons.append(f"Batch matches {rules.batch}")
                else:
                    eligible = False
                    reasons.append(f"Batch {student.batch or 'unknown'} does not match {rules.batch}")
            if rules.degree is not None:
                if (student.degree or "").strip().casefold() == rules.degree.strip().casefold():
                    reasons.append(f"Degree matches {rules.degree}")
                else:
                    eligible = False
                    reasons.append(f"Degree {student.degree or 'unknown'} does not match {rules.degree}")
            eligible = self._check_percentage(student.tenth_percentage, rules.minimum_10th_percentage, eligible, reasons, "10th")
            eligible = self._check_percentage(student.twelfth_percentage, rules.minimum_12th_percentage, eligible, reasons, "12th")
            eligible = self._check_percentage(student.diploma_percentage, rules.minimum_diploma_percentage, eligible, reasons, "Diploma")

            self.db.add(EligibilityResult(
                opportunity_id=opportunity.id,
                student_id=student.id,
                eligible=eligible,
                reason="; ".join(reasons),
            ))
            results.append(StudentResult(
                student_id=student.id,
                usn=student.usn,
                name=student.name,
                email=student.email,
                dept=student.dept,
                batch=student.batch,
                cgpa=student.cgpa,
                backlogs=student.backlogs,
                eligible=eligible,
                reasons=reasons,
            ))
        self.db.commit()
        return results

    @staticmethod
    def _check_percentage(value, minimum: Decimal | None, eligible: bool, reasons: list[str], label: str) -> bool:
        if minimum is None:
            return eligible
        # value may be Decimal, float, str, or None — normalise to Decimal
        if value is None:
            reasons.append(f"{label} percentage not on record — criterion skipped")
            return eligible
        try:
            stripped = str(value).strip()
            if not stripped:
                reasons.append(f"{label} percentage not on record — criterion skipped")
                return eligible
            value_dec = Decimal(stripped)
        except Exception:
            reasons.append(f"{label} percentage not on record — criterion skipped")
            return eligible
        if value_dec >= minimum:
            reasons.append(f"{label} percentage {value_dec} >= {minimum}")
            return eligible
        reasons.append(f"{label} percentage {value_dec} is below {minimum}")
        return False

    @staticmethod
    def _canonical_departments(value: str | None) -> set[str]:
        normalized = (value or "").casefold().replace("&", "and").replace("-", " ").strip()
        # Remove parentheses and extra punctuation for matching
        compact = re.sub(r"[().,]", "", normalized).replace(" ", "")

        aliases = {
            # ── CSE variants → CSE ────────────────────────────────────────────
            "computer science and engineering": "CSE",
            "computer science": "CSE",
            "cse": "CSE",
            "cs": "CSE",
            "core cse": "CSE",
            "core cs": "CSE",
            # ── ISE / IT / IS variants → ISE ─────────────────────────────────
            # Per department rules: IT == IS == ISE == Information Science
            "information science and engineering": "ISE",
            "information science": "ISE",
            "information technology": "ISE",
            "ise": "ISE",
            "is": "ISE",
            "it": "ISE",   # IT maps to ISE per rules
            # ── AIML variants → AIML ─────────────────────────────────────────
            # Per department rules: AI-ML == AI&ML == CSE(AI&ML)
            "ai and ml": "AIML",
            "ai ml": "AIML",
            "ai-ml": "AIML",
            "aiml": "AIML",
            "aiandml": "AIML",
            "cseaiml": "AIML",
            "cseaiandml": "AIML",
            "csaiandml": "AIML",
            "csaiml": "AIML",
            "cse(aiml)": "AIML",
            "cs(aiml)": "AIML",
            "cse(aiandml)": "AIML",
            "artificial intelligence and machine learning": "AIML",
            # ── AIDS variants → AIDS ──────────────────────────────────────────
            # Per department rules: AI-DS == AI&DS == CSE(AI&DS)
            "ai and ds": "AIDS",
            "ai ds": "AIDS",
            "ai-ds": "AIDS",
            "aids": "AIDS",
            "aiands": "AIDS",
            "aiandds": "AIDS",
            "cseaids": "AIDS",
            "cse(aids)": "AIDS",
            "cs(aids)": "AIDS",
            "cse(aiandds)": "AIDS",
            "artificial intelligence and data science": "AIDS",
            # ── ECE / EEE ─────────────────────────────────────────────────────
            "ece": "ECE",
            "eee": "EEE",
            "electronics and communication": "ECE",
            "electronics and communication engineering": "ECE",
            "electronics and electrical": "EEE",
            "electronics and electrical engineering": "EEE",
        }

        # Try full normalized string first
        if normalized in aliases:
            return {aliases[normalized]}
        # Try compact (no spaces/parens)
        if compact in aliases:
            return {aliases[compact]}
        # Try substring matching for known canonical names
        for phrase, canonical in aliases.items():
            if phrase in normalized:
                return {canonical}
        # Fallback: return compact uppercase
        return {compact.upper()} if compact else set()
