from functools import lru_cache
from pathlib import Path

from pydantic import field_validator
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    app_name: str = "Placement Agentic AI"
    app_env: str = "development"
    api_prefix: str = "/api"
    database_url: str = "mysql+pymysql://placement_user:change-me@127.0.0.1:3306/email_agent"
    gmail_account: str = "placement.agent.gsss@gmail.com"
    gmail_account_2: str | None = None        # optional second inbox
    public_api_base_url: str = "http://127.0.0.1:8000"
    gmail_app_password: str | None = None
    gmail_app_password_2: str | None = None   # falls back to gmail_app_password if not set
    # Placement Officer (PO) who sends placement emails to the placement inbox
    po_email: str = "placement.office.gsss@gmail.com"
    # coordinator_email receives deadline alerts and summary reports
    coordinator_email: str = "placement.office.gsss@gmail.com"
    llm_api_key: str | None = None
    llm_model: str | None = None

    @field_validator("llm_model", mode="before")
    @classmethod
    def _blank_llm_model_to_none(cls, v):
        if isinstance(v, str) and v.strip() == "":
            return None
        return v
    ollama_base_url: str = "http://127.0.0.1:11434"
    llm_timeout_seconds: float = 60.0
    # Google Group that receives student notifications
    google_group_email: str = "cse-aiml-placement@googlegroups.com"
    # dry_run=True means emails are composed but not sent (safe default)
    dry_run: bool = True
    # test_mode=False → normal production mode; True was legacy inverted gate
    test_mode: bool = False
    allow_google_group_delivery: bool = True
    gmail_imap_host: str = "imap.gmail.com"
    gmail_smtp_host: str = "smtp.gmail.com"
    gmail_smtp_port: int = 465
    inbox_poll_interval_minutes: int = 60
    inbox_poll_enabled: bool = True
    attachment_max_bytes: int = 15_000_000
    export_directory: str = "exports"
    token_secret: str = "change-this-development-secret"
    token_ttl_minutes: int = 1440
    # Comma-separated minutes-before-deadline values for alert triggers
    deadline_alert_minutes: str = "1440,60,30"
    cors_origins: str = "http://localhost:5173"

    model_config = SettingsConfigDict(
        # parents[2] = app/core → app → backend (project root)
        env_file=Path(__file__).resolve().parents[2] / ".env",
        extra="ignore",
        case_sensitive=False,
    )

    @property
    def deadline_alert_values(self) -> list[int]:
        return [int(item.strip()) for item in self.deadline_alert_minutes.split(",") if item.strip()]

    @property
    def cors_origin_values(self) -> list[str]:
        return [item.strip() for item in self.cors_origins.split(",") if item.strip()]


@lru_cache
def get_settings() -> Settings:
    return Settings()
