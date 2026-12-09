<?php

namespace App\Http\Requests;

use App\Models\EmailSecuritySetting;
use App\Support\SecurityInputSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmailSecuritySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $fromAddr = SecurityInputSanitizer::sanitizeEmail($this->input('from_address'));
        $replyTo = SecurityInputSanitizer::sanitizeEmail($this->input('reply_to_address'));

        $this->merge([
            'mailer' => strtolower(SecurityInputSanitizer::cleanText($this->input('mailer', 'smtp'))),
            'smtp_host' => SecurityInputSanitizer::sanitizeHost($this->input('smtp_host')),
            'smtp_port' => SecurityInputSanitizer::sanitizeInt($this->input('smtp_port'), 587),
            'smtp_encryption' => strtolower(SecurityInputSanitizer::cleanText($this->input('smtp_encryption', 'tls'))),
            'smtp_username' => SecurityInputSanitizer::cleanNullableText($this->input('smtp_username')),
            'smtp_password' => SecurityInputSanitizer::sanitizeSecret($this->input('smtp_password')),
            'clear_smtp_password' => $this->boolean('clear_smtp_password'),
            'from_address' => $fromAddr !== '' ? $fromAddr : null,
            'from_name' => SecurityInputSanitizer::cleanText($this->input('from_name', 'Guru Hospital')) ?: 'Guru Hospital',
            'reply_to_address' => $replyTo !== '' ? $replyTo : null,
            'allow_password_change' => $this->boolean('allow_password_change'),
            'otp_expiry_minutes' => SecurityInputSanitizer::sanitizeInt($this->input('otp_expiry_minutes'), 10),
            'otp_max_attempts' => SecurityInputSanitizer::sanitizeInt($this->input('otp_max_attempts'), 5),
        ]);
    }

    public function rules(): array
    {
        return [
            'mailer' => ['required', Rule::in(['smtp'])],
            'smtp_host' => ['nullable', 'required_if:allow_password_change,true', 'string', 'max:255', 'regex:/^[a-z0-9.-]+$/i'],
            'smtp_port' => ['required', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['required', Rule::in(EmailSecuritySetting::ENCRYPTIONS)],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:500'],
            'clear_smtp_password' => ['required', 'boolean'],
            'from_address' => ['nullable', 'required_if:allow_password_change,true', 'string', 'email:rfc', 'max:255'],
            'from_name' => ['required', 'string', 'max:150'],
            'reply_to_address' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'allow_password_change' => ['required', 'boolean'],
            'otp_expiry_minutes' => ['required', 'integer', 'between:3,30'],
            'otp_max_attempts' => ['required', 'integer', 'between:3,10'],
        ];
    }

    public function messages(): array
    {
        return [
            'smtp_host.required_if' => 'SMTP Host is required when activating Password Change via Email OTP.',
            'smtp_host.regex' => 'SMTP Host must be a valid domain name or IP address.',
            'from_address.required_if' => 'From Email Address is required when activating Password Change via Email OTP.',
        ];
    }
}
