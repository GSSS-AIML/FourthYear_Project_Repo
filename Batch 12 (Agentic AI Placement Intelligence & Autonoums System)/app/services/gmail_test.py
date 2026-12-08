import email
import email
import imaplib
import smtplib
import ssl
from dataclasses import dataclass, field
from email.header import decode_header
from email.message import EmailMessage
from email import message_from_bytes
from pathlib import Path

from app.core.config import get_settings


@dataclass(frozen=True)
class GmailMessage:
    message_id: str
    sender: str
    recipient: str
    subject: str
    body: str
    attachments: tuple[tuple[str, str, bytes], ...] = ()
    raw_bytes: bytes = field(default=b"", compare=False, hash=False)


class GmailTestAdapter:
    """Minimal app-password adapter for development. OAuth should replace this in production."""

    def __init__(self) -> None:
        self.settings = get_settings()
        if not self.settings.gmail_app_password:
            raise RuntimeError("GMAIL_APP_PASSWORD is not configured")

    def latest_hod_message(self) -> GmailMessage:
        messages = self.unread_hod_messages(limit=1)
        if not messages:
            raise LookupError("No unread PO email addressed to the placement mailbox was found")
        return messages[-1]

    def unread_hod_messages(self, limit: int = 50, account: str | None = None) -> list[GmailMessage]:
        acc = account or self.settings.gmail_account
        pw  = (
            self.settings.gmail_app_password_2
            if (account and account == self.settings.gmail_account_2 and self.settings.gmail_app_password_2)
            else self.settings.gmail_app_password
        )
        with imaplib.IMAP4_SSL(self.settings.gmail_imap_host) as mailbox:
            mailbox.login(acc, pw)
            mailbox.select("INBOX")
            status, data = mailbox.search(None, f'(UNSEEN FROM "{self.settings.po_email}")')
            if status != "OK" or not data or not data[0].split():
                return []
            messages = []
            for message_number in data[0].split()[-limit:]:
                status, fetched = mailbox.fetch(message_number, "(RFC822)")
                if status != "OK":
                    continue
                raw = next(part[1] for part in fetched if isinstance(part, tuple))
                parsed = email.message_from_bytes(raw)
                messages.append(GmailMessage(
                    parsed.get("Message-ID", "").strip(),
                    parsed.get("From", "").strip(),
                    parsed.get("To", "").strip(),
                    self._decode(parsed.get("Subject", "")),
                    self._body(parsed),
                    self._attachments(parsed),
                    raw,
                ))
            return messages

    def mark_seen(self, message_id: str, account: str | None = None) -> None:
        acc = account or self.settings.gmail_account
        pw  = (
            self.settings.gmail_app_password_2
            if (account and account == self.settings.gmail_account_2 and self.settings.gmail_app_password_2)
            else self.settings.gmail_app_password
        )
        with imaplib.IMAP4_SSL(self.settings.gmail_imap_host) as mailbox:
            mailbox.login(acc, pw)
            mailbox.select("INBOX")
            status, data = mailbox.search(None, f'FROM "{self.settings.po_email}"')
            if status != "OK":
                return
            for sequence in data[0].split():
                status, fetched = mailbox.fetch(sequence, "(BODY.PEEK[HEADER.FIELDS (MESSAGE-ID)])")
                if status == "OK" and message_id.encode() in b"".join(part[1] for part in fetched if isinstance(part, tuple)):
                    mailbox.store(sequence, "+FLAGS", "\\Seen")
                    return

    def forward_to_group(self, original_message, subject: str) -> None:
        """
        True forward — relay the original raw RFC 822 email to the Google Group.
        Only the envelope recipient (RCPT TO) is changed; the message content,
        headers, attachments and formatting are identical to what PO sent.
        """
        if not original_message.raw_bytes:
            # Fallback: compose a new message if raw bytes not available
            msg = EmailMessage()
            msg["From"] = self.settings.gmail_account
            msg["To"] = self.settings.google_group_email
            msg["Subject"] = f"Fwd: {subject}"
            msg.set_content(original_message.body)
            for filename, mime_type, content in original_message.attachments:
                maintype, subtype = (mime_type.split("/", 1) + ["octet-stream"])[:2]
                msg.add_attachment(content, maintype=maintype, subtype=subtype, filename=filename)
            raw_to_send = msg.as_bytes()
        else:
            # Parse the original, update only To/Cc headers so it arrives as a forward
            import copy
            from email import message_from_bytes as _parse
            msg = _parse(original_message.raw_bytes)
            # Replace recipient headers — keep everything else untouched
            del msg["To"]
            del msg["Cc"]
            del msg["Bcc"]
            msg["To"] = self.settings.google_group_email
            # Keep original From so group members see PO as sender
            raw_to_send = msg.as_bytes()

        context = ssl.create_default_context()
        with smtplib.SMTP_SSL(self.settings.gmail_smtp_host, self.settings.gmail_smtp_port, context=context) as smtp:
            smtp.login(self.settings.gmail_account, self.settings.gmail_app_password)
            # Use sendmail (low-level) so we control envelope sender & recipient exactly
            smtp.sendmail(
                self.settings.gmail_account,          # envelope From
                self.settings.google_group_email,     # envelope To
                raw_to_send,
            )

    def send_test_report(self, recipient: str, subject: str, body: str) -> None:
        self.send_message(recipient, subject, body)

    def send_message(self, recipient: str, subject: str, body: str, attachments: list[tuple[str, bytes, str]] | None = None, html_body: str | None = None) -> None:
        import time
        message = EmailMessage()
        message["From"] = self.settings.gmail_account
        message["To"] = recipient
        message["Subject"] = subject
        message.set_content(body)  # plain-text fallback
        if html_body:
            message.add_alternative(html_body, subtype="html")
        for filename, content, mime_type in attachments or []:
            maintype, subtype = (mime_type.split("/", 1) + ["octet-stream"])[:2]
            message.add_attachment(content, maintype=maintype, subtype=subtype, filename=filename)
        context = ssl.create_default_context()
        last_exc = None
        for attempt in range(3):  # retry up to 3 times for transient network errors
            try:
                with smtplib.SMTP_SSL(self.settings.gmail_smtp_host, self.settings.gmail_smtp_port, context=context) as smtp:
                    smtp.login(self.settings.gmail_account, self.settings.gmail_app_password)
                    smtp.send_message(message)
                return  # success
            except (OSError, smtplib.SMTPException) as exc:
                last_exc = exc
                if attempt < 2:
                    time.sleep(2 ** attempt)  # 1s, 2s backoff
        raise last_exc

    @staticmethod
    def _decode(value: str) -> str:
        parts = decode_header(value)
        return "".join(part.decode(charset or "utf-8", errors="replace") if isinstance(part, bytes) else part for part, charset in parts)

    @classmethod
    def _body(cls, message: email.message.Message) -> str:
        if message.is_multipart():
            parts = []
            for part in message.walk():
                if part.get_content_type() == "text/plain" and part.get_content_disposition() != "attachment":
                    payload = part.get_payload(decode=True) or b""
                    parts.append(payload.decode(part.get_content_charset() or "utf-8", errors="replace"))
            return "\n".join(parts)
        payload = message.get_payload(decode=True) or b""
        return payload.decode(message.get_content_charset() or "utf-8", errors="replace")

    @classmethod
    def _attachments(cls, message: email.message.Message) -> tuple[tuple[str, str, bytes], ...]:
        attachments = []
        for part in message.walk():
            filename = part.get_filename()
            if not filename:
                continue
            content = part.get_payload(decode=True) or b""
            attachments.append((cls._decode(filename), part.get_content_type(), content))
        return tuple(attachments)
