<?php

namespace App\Http\Requests;

use App\Support\SecurityInputSanitizer;
use Illuminate\Foundation\Http\FormRequest;

class TestEmailSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'test_recipient_email' => SecurityInputSanitizer::sanitizeEmail(
                $this->input('test_recipient_email', $this->user()?->email)
            ),
        ]);
    }

    public function rules(): array
    {
        return [
            'test_recipient_email' => ['required', 'string', 'email:rfc', 'max:255'],
        ];
    }
}
