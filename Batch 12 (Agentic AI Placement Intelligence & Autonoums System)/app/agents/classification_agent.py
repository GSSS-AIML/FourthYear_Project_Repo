from dataclasses import dataclass
from decimal import Decimal


@dataclass(frozen=True)
class ClassificationDecision:
    classification: str
    confidence: Decimal
    reason: str


class OpportunityClassificationAgent:
    def classify(self, mandatory_status: str, confidence: Decimal, reason: str) -> ClassificationDecision:
        classification = "MANDATORY" if mandatory_status.upper() == "MANDATORY" else "OPTIONAL"
        if classification == "MANDATORY":
            return ClassificationDecision(classification, confidence, reason)
        return ClassificationDecision(
            classification,
            max(confidence, Decimal("0.70")),
            reason if reason else "Mandatory participation was not explicitly mentioned, so the opportunity is optional.",
        )
