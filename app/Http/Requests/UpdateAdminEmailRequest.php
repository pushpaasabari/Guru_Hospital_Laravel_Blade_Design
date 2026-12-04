<?php

namespace App\Http\Requests;

use App\Support\SecurityInputSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => SecurityInputSanitizer::sanitizeEmail($this->input('email')),
            'current_password' => SecurityInputSanitizer::sanitizeSecret($this->input('current_password')) ?? '',
        ]);
    }

    public function rules(): array
    {
        $userId = $this->user()?->id;

        return [
            'email' => ['required', 'string', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($userId)],
            'current_password' => ['required', 'string', 'max:128'],
        ];
    }
}
