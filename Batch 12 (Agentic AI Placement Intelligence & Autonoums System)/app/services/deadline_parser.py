"""
Parse free-text deadline strings from placement emails into Python datetime objects.
All datetimes are stored as naive UTC (converted from IST = UTC+5:30).

Examples handled:
  "31st January 2025", "Jan 31 2025", "31/01/2025", "2025-01-31",
  "31 Jan 2025 5:00 PM", "January 31, 2025 by 11:59 PM",
  "today, 2:00 PM", "tomorrow, 11:45 PM"
"""

import re
from datetime import datetime, date, timedelta, timezone
from typing import Optional

# IST = UTC + 5:30
_IST = timezone(timedelta(hours=5, minutes=30))

_MONTH_MAP = {
    "jan": 1, "january": 1,
    "feb": 2, "february": 2,
    "mar": 3, "march": 3,
    "apr": 4, "april": 4,
    "may": 5,
    "jun": 6, "june": 6,
    "jul": 7, "july": 7,
    "aug": 8, "august": 8,
    "sep": 9, "sept": 9, "september": 9,
    "oct": 10, "october": 10,
    "nov": 11, "november": 11,
    "dec": 12, "december": 12,
}

# Ordered from most-specific to least-specific so the first match wins
_PATTERNS: list[tuple[str, str]] = [
    # ISO: 2025-01-31
    (r"(\d{4})-(\d{1,2})-(\d{1,2})", "ymd"),
    # DD/MM/YYYY or DD-MM-YYYY
    (r"(\d{1,2})[/\-](\d{1,2})[/\-](\d{4})", "dmy"),
    # "31 January 2025" / "31st Jan 2025"
    (r"(\d{1,2})(?:st|nd|rd|th)?\s+([A-Za-z]+)\s+(\d{4})", "dmy_word"),
    # "January 31 2025" / "January 31, 2025"
    (r"([A-Za-z]+)\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})", "mdy_word"),
    # "31 Jan" (no year – assume current/next year)
    (r"(\d{1,2})(?:st|nd|rd|th)?\s+([A-Za-z]+)", "dm_word"),
]

_TIME_PATTERN = re.compile(
    r"(\d{1,2})(?::(\d{2}))?\s*(am|pm|AM|PM)", re.IGNORECASE
)

_RELATIVE = re.compile(r"\b(today|tomorrow)\b", re.IGNORECASE)


def parse_deadline(text: str) -> Optional[datetime]:
    """
    Return a timezone-aware datetime (IST) converted to naive UTC,
    or None if unparseable.
    """
    if not text:
        return None

    cleaned = text.strip()

    # Handle relative words: "today" / "tomorrow"
    rel_match = _RELATIVE.search(cleaned)
    if rel_match:
        base = date.today()
        if rel_match.group(1).lower() == "tomorrow":
            base = base + timedelta(days=1)
        time_obj = _extract_time(cleaned)
        if time_obj is None:
            # Try to infer from "evening/night/morning/afternoon" if no explicit time
            if re.search(r"\bevening\b|\bnight\b", cleaned, re.I):
                from datetime import time as dtime
                time_obj = dtime(20, 0)   # default 8 PM for evening/night
            elif re.search(r"\bmorning\b", cleaned, re.I):
                from datetime import time as dtime
                time_obj = dtime(9, 0)
            elif re.search(r"\bafternoon\b", cleaned, re.I):
                from datetime import time as dtime
                time_obj = dtime(14, 0)
        if time_obj:
            dt_ist = datetime(base.year, base.month, base.day,
                              time_obj.hour, time_obj.minute, tzinfo=_IST)
        else:
            dt_ist = datetime(base.year, base.month, base.day, 23, 59, tzinfo=_IST)
        return dt_ist.astimezone(timezone.utc).replace(tzinfo=None)

    date_obj = _extract_date(cleaned)
    if date_obj is None:
        return None

    time_obj = _extract_time(cleaned)
    if time_obj:
        dt_ist = datetime(date_obj.year, date_obj.month, date_obj.day,
                          time_obj.hour, time_obj.minute, tzinfo=_IST)
    else:
        # Default end-of-day IST when no time is specified
        dt_ist = datetime(date_obj.year, date_obj.month, date_obj.day,
                          23, 59, tzinfo=_IST)

    # Convert IST → naive UTC for DB storage
    return dt_ist.astimezone(timezone.utc).replace(tzinfo=None)


def _extract_date(text: str) -> Optional[date]:
    for pattern, fmt in _PATTERNS:
        match = re.search(pattern, text, re.IGNORECASE)
        if not match:
            continue
        try:
            groups = match.groups()
            if fmt == "ymd":
                return date(int(groups[0]), int(groups[1]), int(groups[2]))
            if fmt == "dmy":
                return date(int(groups[2]), int(groups[1]), int(groups[0]))
            if fmt == "dmy_word":
                month = _MONTH_MAP.get(groups[1].lower())
                if month:
                    return date(int(groups[2]), month, int(groups[0]))
            if fmt == "mdy_word":
                month = _MONTH_MAP.get(groups[0].lower())
                if month:
                    return date(int(groups[2]), month, int(groups[1]))
            if fmt == "dm_word":
                month = _MONTH_MAP.get(groups[1].lower())
                if month:
                    today = date.today()
                    year = today.year
                    candidate = date(year, month, int(groups[0]))
                    if candidate < today:
                        candidate = date(year + 1, month, int(groups[0]))
                    return candidate
        except (ValueError, TypeError):
            continue
    return None


def _extract_time(text: str):
    match = _TIME_PATTERN.search(text)
    if not match:
        return None
    from datetime import time
    hour = int(match.group(1))
    minute = int(match.group(2) or 0)
    meridiem = (match.group(3) or "").lower()
    if meridiem == "pm" and hour != 12:
        hour += 12
    if meridiem == "am" and hour == 12:
        hour = 0
    try:
        return time(hour, minute)
    except ValueError:
        return None


def fmt_ist(dt: datetime | None, fmt: str = "%d %B %Y %I:%M %p IST") -> str:
    """
    Format a naive-UTC datetime (as stored in DB) as an IST string for display.
    Returns 'Not specified' if dt is None.
    """
    if dt is None:
        return "Not specified"
    # DB stores naive UTC — attach UTC tzinfo, then convert to IST
    dt_utc = dt.replace(tzinfo=timezone.utc)
    dt_ist = dt_utc.astimezone(_IST)
    return dt_ist.strftime(fmt)
