from dataclasses import dataclass
from datetime import datetime


@dataclass(frozen=True)
class PlacementEmail:
    message_id: str
    sender: str
    recipient: str
    subject: str
    body: str
    received_at: datetime | None = None
    attachment_paths: tuple[str, ...] = ()


class EmailMonitoringAgent:
    """Inbox integration boundary. Validates that an email came from the allowed sender."""

    def __init__(self, allowed_sender: str):
        self.allowed_sender = allowed_sender.casefold()

    def accept(self, email: PlacementEmail) -> bool:
        """
        Return True if the email's From address matches the allowed sender.
        Handles both bare addresses ('po@example.com') and display-name
        format ('Placement Officer <po@example.com>').
        """
        sender = email.sender.casefold()
        # Extract bare email from "Display Name <email@host>" format
        import re
        match = re.search(r"<([^>]+)>", sender)
        bare = match.group(1).strip() if match else sender.strip()
        return bare == self.allowed_sender
