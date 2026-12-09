<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordChangeOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $otpCode,
        public readonly int $expiryMinutes = 10,
        public readonly bool $isTestEmail = false,
        public readonly ?string $replyToEmail = null,
        public readonly ?string $senderFromAddress = null,
        public readonly ?string $senderFromName = null,
        public readonly bool $isForgotPassword = false,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->isTestEmail
            ? 'Guru Hospital — SMTP Email Configuration Test'
            : ($this->isForgotPassword
                ? 'Guru Hospital — Password Reset Verification OTP'
                : 'Guru Hospital — Password Change Verification OTP');

        $from = $this->senderFromAddress
            ? new Address($this->senderFromAddress, $this->senderFromName ?: 'Guru Hospital')
            : null;

        return new Envelope(
            from: $from,
            replyTo: $this->replyToEmail ? [new Address($this->replyToEmail)] : [],
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->renderHtml(),
        );
    }

    private function renderHtml(): string
    {
        $name = e($this->recipientName);
        $otp = e($this->otpCode);
        $expiry = (int) $this->expiryMinutes;
        $headerSub = $this->isTestEmail
            ? 'Email Credentials &amp; OTP Delivery Verification'
            : ($this->isForgotPassword
                ? 'Forgot Password Recovery Verification'
                : 'Account Password Change Verification');
        $intro = $this->isTestEmail
            ? 'This is a confirmation email verifying that your Super Admin SMTP credentials stored in the database are working properly for sending OTPs.'
            : ($this->isForgotPassword
                ? 'A password reset was requested from the Guru Hospital login page for your account. Enter the 6-digit verification OTP below to reset your password:'
                : 'A request was made to change your Guru Hospital account password. Enter the 6-digit verification OTP below to complete your password update:');
        $codeLabel = $this->isTestEmail ? 'Sample Verification Code' : 'One-Time Verification Code';
        $expiryFooter = $this->isTestEmail
            ? ''
            : "<p style=\"margin:0 0 10px 0;font-size:13px;color:#475569;\">This code expires in <strong>{$expiry} minutes</strong> and can only be used once.</p><p style=\"margin:0;font-size:12.5px;color:#64748b;\">If you did not initiate this request, do not share this code and contact the Hospital Administrator immediately.</p>";

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Guru Hospital Verification</title></head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1b2a2f;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;border:1px solid #e2e8f0;overflow:hidden;">
    <tr>
      <td style="padding:20px 24px;background:#0F5C63;color:#ffffff;">
        <div style="font-size:18px;font-weight:700;letter-spacing:0.3px;">Guru Hospital Clinical System</div>
        <div style="font-size:12px;opacity:0.9;margin-top:2px;">{$headerSub}</div>
      </td>
    </tr>
    <tr>
      <td style="padding:24px;">
        <p style="margin:0 0 12px 0;font-size:14px;">Hello <strong>{$name}</strong>,</p>
        <p style="margin:0 0 16px 0;font-size:14px;line-height:1.5;color:#334155;">{$intro}</p>
        <div style="margin:18px 0;padding:16px;text-align:center;background:#f0fdfa;border:1px solid #99f6e4;border-radius:10px;">
          <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;color:#0f766e;margin-bottom:6px;">{$codeLabel}</div>
          <div style="font-size:28px;font-weight:700;letter-spacing:6px;color:#0F5C63;font-family:'Courier New',monospace;">{$otp}</div>
        </div>
        {$expiryFooter}
      </td>
    </tr>
    <tr>
      <td style="padding:12px 24px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:11px;color:#64748b;">
        Guru Hospital &bull; Clinical Document Workflow Portal
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }
}
