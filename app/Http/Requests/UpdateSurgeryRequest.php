<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasClinicalInputNormalization;
use App\Http\Requests\Concerns\HasNewbornValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSurgeryRequest extends FormRequest
{
    use HasClinicalInputNormalization;
    use HasNewbornValidationRules;

    protected function prepareForValidation(): void
    {
        $this->normalizeUppercaseClinicalInputs();
    }
    public function authorize(): bool
    {
        $admission = $this->route('admission');
        return $this->user()?->can('update', $admission) ?? false;
    }

    public function rules(): array
    {
        return [
            'picme_no' => ['nullable', 'string', 'max:30'],
            'procedure_at' => ['nullable', 'date'],
            'procedure_name' => ['nullable', 'string', 'max:300'],
            'procedure_done' => ['nullable', 'string', 'max:300'],
            'icd_code' => ['nullable', 'string', 'max:60'],
            ...$this->surgicalTeamRules(),
            'procedure_note' => ['nullable', 'string', 'max:15000'],
            'incision' => ['nullable', 'string', 'max:5000'],
            'findings' => ['nullable', 'string', 'max:10000'],
            'complications' => ['nullable', 'string', 'max:5000'],
            'blood_loss_ml' => ['nullable', 'numeric', 'min:0', 'max:20000'],
            'specimen' => ['nullable', 'string', 'max:2000'],
            'drain' => ['nullable', 'string', 'max:2000'],
            'postoperative_orders' => ['nullable', 'string', 'max:10000'],
            'post_operative_diagnosis' => ['nullable', 'string', 'max:3000'],
            'stent_removal_date' => ['nullable', 'date'],

            // Newborns for delivery workflow
            ...$this->newbornRules(),
        ];
    }
}

