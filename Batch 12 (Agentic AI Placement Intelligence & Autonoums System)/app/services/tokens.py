import hashlib
import hmac
import base64
import json
from datetime import UTC, datetime, timedelta

from app.core.config import get_settings


class InterestTokenService:
    def __init__(self) -> None:
        self.settings = get_settings()

    def create(self, opportunity_id: int, student_id: int, ttl_minutes: int | None = None) -> tuple[str, datetime]:
        minutes = ttl_minutes if ttl_minutes is not None else self.settings.token_ttl_minutes
        expires_at = datetime.now(UTC) + timedelta(minutes=minutes)
        payload = {
            "opportunity_id": opportunity_id,
            "student_id": student_id,
            "expires_at": int(expires_at.timestamp()),
        }
        encoded = self._encode(payload)
        token = f"{encoded}.{self._sign(encoded)}"
        return token, expires_at

    def verify(self, token: str) -> dict[str, int] | None:
        try:
            encoded, signature = token.split(".", 1)
            if not hmac.compare_digest(signature, self._sign(encoded)):
                return None
            payload = json.loads(self._decode(encoded))
            if int(payload["expires_at"]) <= int(datetime.now(UTC).timestamp()):
                return None
            return {"opportunity_id": int(payload["opportunity_id"]), "student_id": int(payload["student_id"])}
        except (ValueError, KeyError, TypeError, json.JSONDecodeError):
            return None

    def hash(self, token: str) -> str:
        return hmac.new(
            self.settings.token_secret.encode(),
            token.encode(),
            hashlib.sha256,
        ).hexdigest()

    def _sign(self, encoded: str) -> str:
        return hmac.new(self.settings.token_secret.encode(), encoded.encode(), hashlib.sha256).hexdigest()

    @staticmethod
    def _encode(payload: dict[str, int]) -> str:
        raw = json.dumps(payload, separators=(",", ":")).encode()
        return base64.urlsafe_b64encode(raw).decode().rstrip("=")

    @staticmethod
    def _decode(encoded: str) -> str:
        return base64.urlsafe_b64decode(encoded + "=" * (-len(encoded) % 4)).decode()

    @staticmethod
    def is_expired(expires_at: datetime) -> bool:
        current = datetime.now(UTC)
        if expires_at.tzinfo is None:
            expires_at = expires_at.replace(tzinfo=UTC)
        return current >= expires_at
