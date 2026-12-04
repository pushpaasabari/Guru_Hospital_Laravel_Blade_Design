<?php

namespace App\Http\Requests;

use App\Support\SecurityInputSanitizer;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePasswordWithOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'current_password' => SecurityInputSanitizer::sanitizeSecret($this->input('current_password')) ?? '',
            'otp' => SecurityInputSanitizer::sanitizeOtp($this->input('otp')),
            'new_password' => SecurityInputSanitizer::sanitizeSecret($this->input('new_password')) ?? '',
            'new_password_confirmation' => SecurityInputSanitizer::sanitizeSecret($this->input('new_password_confirmation')) ?? '',
            'logout_other_sessions' => $this->boolean('logout_other_sessions', true),
        ]);
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:128'],
            'otp' => ['required', 'digits:6'],
            'new_password' => ['required', 'string', 'min:8', 'max:128', 'confirmed', 'different:current_password'],
            'logout_other_sessions' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'otp.digits' => 'The Email OTP must be a valid 6-digit code.',
            'new_password.different' => 'The new password must be different from your current password.',
        ];
    }
}
