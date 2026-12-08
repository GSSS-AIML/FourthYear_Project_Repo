"""
Background services:

1. ImapIdleListener      — PUSH-based. Gmail notifies within ~1 s of new mail.
                           Replaces the old timed poll entirely.
                           Falls back to a manual poll on reconnect so nothing
                           is missed during a connection gap.

2. DeadlineAlertScheduler — checks upcoming deadlines every 60 s and emails
                            the coordinator at T-24h / T-1h / T-30min.
"""

import logging
import threading

from app.core.config import get_settings
from app.core.database import SessionLocal
from app.services.deadline_alert import DeadlineAlertService
from app.workflows.email_workflow import PlacementEmailWorkflow

logger = logging.getLogger(__name__)


# ── Kept for the /emails/poll API endpoint and backward compat ────────────────
class PlacementInboxScheduler:
    """
    Manual / fallback poller.  The IDLE listener is the primary trigger.
    This class is still wired to POST /emails/poll for manual use.
    """

    def __init__(self) -> None:
        self.settings = get_settings()

    def start(self) -> None:
        pass   # IDLE listener is started instead — see main.py

    def stop(self) -> None:
        pass

    def poll(self) -> list[dict]:
        db = SessionLocal()
        try:
            return PlacementEmailWorkflow(db).run_unread()
        except Exception as exc:
            logger.error("Manual poll error: %s", exc, exc_info=True)
            return []
        finally:
            db.close()


# ── Deadline alert scheduler ──────────────────────────────────────────────────
class DeadlineAlertScheduler:
    """Runs every 60 seconds; sends alerts to coordinator before deadlines."""

    _CHECK_INTERVAL_SECONDS = 60

    def __init__(self) -> None:
        self._stop_event = threading.Event()
        self._thread: threading.Thread | None = None

    def start(self) -> None:
        if self._thread:
            return
        self._thread = threading.Thread(
            target=self._loop, name="placement-deadline-alert", daemon=True
        )
        self._thread.start()
        logger.info(
            "Deadline alert scheduler started (checking every %ds)",
            self._CHECK_INTERVAL_SECONDS,
        )

    def stop(self) -> None:
        self._stop_event.set()
        if self._thread and self._thread.is_alive():
            self._thread.join(timeout=5)
        self._thread = None

    def check_now(self) -> list[dict]:
        db = SessionLocal()
        try:
            return DeadlineAlertService(db).run()
        except Exception as exc:
            logger.error("Deadline alert error: %s", exc, exc_info=True)
            return []
        finally:
            db.close()

    def _loop(self) -> None:
        while not self._stop_event.wait(self._CHECK_INTERVAL_SECONDS):
            self.check_now()
