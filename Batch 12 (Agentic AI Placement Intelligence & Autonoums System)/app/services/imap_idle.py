"""
IMAP IDLE Listener
──────────────────
Watches one or two Gmail inboxes (primary and optionally a second)
simultaneously using one thread per inbox.

When a new mail arrives on either inbox:
  1. Exits IDLE
  2. Calls PlacementEmailWorkflow.run_unread() — which fetches all unread PO mails
     from THAT inbox and processes them.
  3. Deduplication: before processing, each message_id is checked against the DB.
     If already processed (exists in placement_opportunity), it is skipped.
     This ensures that the same mail forwarded to both inboxes is processed only once.
  4. Re-enters IDLE

IDLE sessions are refreshed every 29 minutes (Gmail enforces a 30-min limit).
Reconnects with exponential back-off on connection loss.
"""

from __future__ import annotations

import imaplib
import logging
import socket
import threading
import time

from app.core.config import get_settings
from app.core.database import SessionLocal
from app.workflows.email_workflow import PlacementEmailWorkflow

logger = logging.getLogger(__name__)

_IDLE_REFRESH_SECONDS = 29 * 60
_BACKOFF_START = 1
_BACKOFF_MAX   = 60


class _SingleInboxListener:
    """IMAP IDLE watcher for one Gmail account."""

    def __init__(self, account: str, password: str, stop_event: threading.Event) -> None:
        self.account     = account
        self.password    = password
        self._stop_event = stop_event
        self.settings    = get_settings()

    def run(self) -> None:
        backoff = _BACKOFF_START
        while not self._stop_event.is_set():
            try:
                self._idle_session()
                backoff = _BACKOFF_START
            except Exception as exc:
                if self._stop_event.is_set():
                    break
                logger.warning(
                    "IMAP IDLE [%s] connection lost (%s: %s) — reconnecting in %ds",
                    self.account, type(exc).__name__, exc, backoff,
                )
                self._stop_event.wait(backoff)
                backoff = min(backoff * 2, _BACKOFF_MAX)

    def _idle_session(self) -> None:
        if not self.password:
            logger.error("IMAP IDLE [%s]: no app password — listener disabled", self.account)
            self._stop_event.wait()
            return

        with imaplib.IMAP4_SSL(self.settings.gmail_imap_host) as imap:
            imap.login(self.account, self.password)
            imap.select("INBOX")
            logger.info("IMAP IDLE [%s]: connected, watching INBOX", self.account)

            # Process any mails that arrived before/during reconnect in background
            threading.Thread(
                target=self._process_new_mail,
                name=f"imap-startup-{self.account}",
                daemon=True,
            ).start()

            idle_started_at = time.monotonic()
            imap.send(b"%s IDLE\r\n" % imap._new_tag())
            line = imap.readline()
            if not line.lower().startswith(b"+"):
                raise RuntimeError(f"IDLE not accepted: {line!r}")

            logger.info("IMAP IDLE [%s]: idling — waiting for push", self.account)
            imap.sock.settimeout(20)

            while not self._stop_event.is_set():
                if time.monotonic() - idle_started_at > _IDLE_REFRESH_SECONDS:
                    self._done_idle(imap)
                    logger.debug("IMAP IDLE [%s]: refreshing session", self.account)
                    imap.send(b"%s IDLE\r\n" % imap._new_tag())
                    imap.readline()
                    idle_started_at = time.monotonic()

                try:
                    data = imap.readline()
                except (socket.timeout, OSError, TimeoutError):
                    continue

                if not data:
                    raise ConnectionResetError("Server closed IDLE connection")

                line_str = data.decode(errors="replace").strip()
                logger.debug("IMAP IDLE [%s] raw: %s", self.account, line_str)

                if "EXISTS" in line_str:
                    logger.info("IMAP IDLE [%s]: new mail detected → processing", self.account)
                    self._done_idle(imap)
                    # Dispatch processing to a background thread so the IDLE
                    # connection is re-established immediately and the next
                    # EXISTS notification is never missed while the pipeline runs.
                    t = threading.Thread(
                        target=self._process_new_mail,
                        name=f"imap-process-{self.account}",
                        daemon=True,
                    )
                    t.start()
                    imap.send(b"%s IDLE\r\n" % imap._new_tag())
                    imap.readline()
                    idle_started_at = time.monotonic()

            try:
                self._done_idle(imap)
            except Exception:
                pass

    @staticmethod
    def _done_idle(imap: imaplib.IMAP4_SSL) -> None:
        imap.send(b"DONE\r\n")
        for _ in range(10):
            line = imap.readline()
            if b"OK" in line and b"IDLE" in line.upper():
                break

    def _process_new_mail(self) -> None:
        db = SessionLocal()
        try:
            results = PlacementEmailWorkflow(db).run_unread(account=self.account)
            if results:
                logger.info(
                    "IMAP IDLE [%s]: processed %d email(s) — %s",
                    self.account, len(results),
                    [r.get("opportunity_id") or r.get("error", "?") for r in results],
                )
        except Exception as exc:
            logger.error("IMAP IDLE [%s]: workflow error — %s", self.account, exc, exc_info=True)
        finally:
            db.close()


class ImapIdleListener:
    """
    Starts one IMAP IDLE thread per configured inbox.
    If GMAIL_ACCOUNT_2 is set, both inboxes are watched simultaneously.
    Message-ID deduplication is handled in PlacementEmailWorkflow.run_unread().
    """

    def __init__(self) -> None:
        self.settings    = get_settings()
        self._stop_event = threading.Event()
        self._threads: list[threading.Thread] = []

    def start(self) -> None:
        if self._threads:
            return
        self._stop_event.clear()

        accounts = [(self.settings.gmail_account,
                     self.settings.gmail_app_password or "")]
        if self.settings.gmail_account_2:
            pw2 = self.settings.gmail_app_password_2 or self.settings.gmail_app_password or ""
            accounts.append((self.settings.gmail_account_2, pw2))

        for account, password in accounts:
            listener = _SingleInboxListener(account, password, self._stop_event)
            t = threading.Thread(
                target=listener.run,
                name=f"imap-idle-{account}",
                daemon=True,
            )
            t.start()
            self._threads.append(t)
            logger.info(
                "IMAP IDLE listener started — watching %s for mail from %s",
                account, self.settings.po_email,
            )

    def stop(self) -> None:
        self._stop_event.set()
        for t in self._threads:
            if t.is_alive():
                t.join(timeout=10)
        self._threads.clear()
        logger.info("IMAP IDLE listener stopped")

    @property
    def is_running(self) -> bool:
        return any(t.is_alive() for t in self._threads)
