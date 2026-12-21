<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecruitmentDocument extends Model
{
    public const CATEGORIES = [
        'resume' => 'Resume / CV',
        'application_form' => 'Signed Application Form',
        'id_proof' => 'ID Proof (Aadhaar / PAN)',
        'education' => 'Educational Certificate',
        'registration' => 'Council Registration Certificate',
        'experience' => 'Experience / Relieving Letter',
        'medical_report' => 'Medical Lab / Chest X-Ray Report',
        'medical_fitness' => 'Signed Medical Fitness Certificate',
        'appointment_order' => 'Signed Appointment Order',
        'other' => 'Other Document',
    ];

    protected $fillable = [
        'application_id',
        'category',
        'title',
        'original_name',
        'disk_path',
        'mime_type',
        'file_size_bytes',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(StaffApplication::class, 'application_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function humanFileSize(): string
    {
        $bytes = (int) $this->file_size_bytes;
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return number_format($bytes / (1024 * 1024), 2).' MB';
    }
}
