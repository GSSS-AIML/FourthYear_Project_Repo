from app.repositories.eligibility import EligibilityRepository


class EligibilityEngine:
    def __init__(self, repository: EligibilityRepository):
        self.repository = repository

    def evaluate(self, opportunity, rules):
        return self.repository.evaluate(opportunity, rules)
