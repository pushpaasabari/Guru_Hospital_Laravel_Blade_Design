<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DatabaseBackupMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $archivePath,
        public readonly string $fileName,
        public readonly string $databaseDriver,
        public readonly string $databaseName,
        public readonly string $humanSize,
        public readonly string $triggerType,
        public readonly string $createdAtIst,
        public readonly ?string $sha256Checksum = null,
        public readonly ?string $passwordHint = null,
        public readonly bool $includeChecksum = true,
        public readonly ?string $replyToEmail = null,
        public readonly ?string $senderFromAddress = null,
        public readonly ?string $senderFromName = null,
    ) {}

    public function envelope(): Envelope
    {
        $from = $this->senderFromAddress
            ? new Address($this->senderFromAddress, $this->senderFromName ?: 'Guru Hospital Backups')
            : null;

        return new Envelope(
            from: $from,
            replyTo: $this->replyToEmail ? [new Address($this->replyToEmail)] : [],
            subject: "Guru Hospital — Protected Database Backup ({$this->createdAtIst})",
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->renderHtml(),
        );
    }

    /**
     * Attach the AES-256 password-protected ZIP backup file.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromPath($this->archivePath)
                ->as($this->fileName)
                ->withMime('application/zip'),
        ];
    }

    private function renderHtml(): string
    {
        $fileName = e($this->fileName);
        $driver = e(strtoupper($this->databaseDriver));
        $dbName = e($this->databaseName);
        $size = e($this->humanSize);
        $trigger = e(ucfirst($this->triggerType));
        $timestamp = e($this->createdAtIst);

        $checksumRow = ($this->includeChecksum && $this->sha256Checksum)
            ? '<tr><td style="padding:6px 0;color:#64748b;font-size:12.5px;">SHA-256 Checksum</td><td style="padding:6px 0;font-family:monospace;font-size:12px;color:#0f172a;word-break:break-all;">'.e($this->sha256Checksum).'</td></tr>'
            : '';

        $hintRow = $this->passwordHint
            ? '<tr><td style="padding:6px 0;color:#64748b;font-size:12.5px;">Password Hint</td><td style="padding:6px 0;font-size:13px;color:#0f172a;">'.e($this->passwordHint).'</td></tr>'
            : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Guru Hospital Protected Database Backup</title></head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1b2a2f;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;border:1px solid #e2e8f0;overflow:hidden;">
    <tr>
      <td style="padding:20px 24px;background:#0F5C63;color:#ffffff;">
        <div style="font-size:18px;font-weight:700;letter-spacing:0.3px;">Guru Hospital Clinical System</div>
        <div style="font-size:12.5px;opacity:0.9;margin-top:3px;">Encrypted AES-256 Protected Database Backup</div>
      </td>
    </tr>
    <tr>
      <td style="padding:24px;">
        <p style="margin:0 0 14px 0;font-size:14px;line-height:1.5;">
          A password-protected (<strong>AES-256 ZIP</strong>) backup of the Guru Hospital database has been generated and attached to this email.
        </p>

        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-top:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0;margin:14px 0;">
          <tr>
            <td style="padding:8px 0;color:#64748b;font-size:12.5px;width:155px;">Archive File</td>
            <td style="padding:8px 0;font-family:monospace;font-size:12.5px;font-weight:700;color:#0f172a;">{$fileName}</td>
          </tr>
          <tr>
            <td style="padding:6px 0;color:#64748b;font-size:12.5px;">Timestamp (IST)</td>
            <td style="padding:6px 0;font-size:13px;color:#0f172a;">{$timestamp}</td>
          </tr>
          <tr>
            <td style="padding:6px 0;color:#64748b;font-size:12.5px;">Database Engine</td>
            <td style="padding:6px 0;font-size:13px;color:#0f172a;">{$driver} ({$dbName})</td>
          </tr>
          <tr>
            <td style="padding:6px 0;color:#64748b;font-size:12.5px;">Archive Size</td>
            <td style="padding:6px 0;font-size:13px;font-weight:600;color:#0f172a;">{$size}</td>
          </tr>
          <tr>
            <td style="padding:6px 0;color:#64748b;font-size:12.5px;">Trigger Source</td>
            <td style="padding:6px 0;font-size:13px;color:#0f172a;">{$trigger}</td>
          </tr>
          {$checksumRow}
          {$hintRow}
        </table>

        <div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;padding:12px 14px;font-size:12.5px;color:#334155;line-height:1.5;">
          <strong>Security Notice:</strong> This ZIP file is protected using AES-256 encryption. For security, the archive password is never included in the email body. Use your configured Administrator Backup Encryption Password inside <em>Administration &rarr; Restore Backup</em> or an AES-256 ZIP tool to open or restore this archive.
        </div>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }
}
