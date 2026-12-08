"""
Placement Agentic AI — FastAPI application entry point.

On startup:
  1. Creates all DB tables (safe, idempotent)
  2. Starts ImapIdleListener   — PUSH-based. Gmail notifies within ~1 s of
                                  new mail from the Placement Officer (PO). No polling.
  3. Starts DeadlineAlertScheduler — fires coordinator alerts at T-24h/1h/30min

Flow when a new email arrives:
  PO email → placement inbox
        ↓  IMAP IDLE push (< 2 seconds)
  AI analysis (regex / Ollama)
        ↓
  Eligibility check against all 42 students
        ↓
  MANDATORY → report + Excel + PDF sent to coordinator
              original email forwarded to Google Group
              individual notice → each eligible student
  OPTIONAL  → report to coordinator
              YES/NO interest link → each eligible student
              student clicks YES → Excel report emailed at T-30min
"""

import logging
from contextlib import asynccontextmanager

from fastapi import FastAPI
from fastapi.middleware.cors import CORSMiddleware

from app.api.routes import router
from app.core.config import get_settings
from app.core.database import Base, engine
from app.services.imap_idle import ImapIdleListener
from app.services.scheduler import DeadlineAlertScheduler

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s | %(levelname)-8s | %(name)s | %(message)s",
)
logger = logging.getLogger(__name__)

settings = get_settings()
idle_listener   = ImapIdleListener()
alert_scheduler = DeadlineAlertScheduler()


@asynccontextmanager
async def lifespan(_app: FastAPI):
    Base.metadata.create_all(bind=engine)
    logger.info("Database tables verified / created")

    # ── IMAP IDLE: instant push when new mail arrives ──────────────────────
    idle_listener.start()

    # ── Deadline alerts: every 60 s ────────────────────────────────────────
    alert_scheduler.start()

    logger.info(
        "System ready — IMAP IDLE watching %s | alerts every 60 s | dry_run=%s",
        settings.gmail_account,
        settings.dry_run,
    )

    yield  # ── application runs ─────────────────────────────────────────────

    idle_listener.stop()
    alert_scheduler.stop()
    logger.info("Shutdown complete")


app = FastAPI(
    title=settings.app_name,
    version="1.0.0",
    description=(
        "Automated placement email processing. "
        "Watches the placement inbox via IMAP IDLE, "
        "analyses with AI, notifies eligible students and coordinator."
    ),
    lifespan=lifespan,
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=False,
    allow_methods=["GET", "POST", "OPTIONS"],
    allow_headers=["*"],
)

app.include_router(router, prefix=settings.api_prefix)


@app.get("/")
def root():
    return {
        "name": settings.app_name,
        "version": "1.0.0",
        "status": "running",
        "docs": "/docs",
        "mode": "LIVE" if not settings.dry_run else "DRY_RUN",
        "imap_idle": "active",
        "watching": settings.gmail_account,
        "po_email": settings.po_email,
        "student_group": settings.google_group_email,
    }
