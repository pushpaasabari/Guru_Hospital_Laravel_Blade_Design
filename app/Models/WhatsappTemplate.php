<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class WhatsappTemplate extends Model
{
    public const CATEGORY_LABELS = [
        WhatsappMessageLog::CATEGORY_GREETING => 'Bulk Greeting / Wishes',
        WhatsappMessageLog::CATEGORY_DISCHARGE => 'Discharge Intimation',
        WhatsappMessageLog::CATEGORY_FOLLOW_UP => 'Follow-Up Reminder',
        WhatsappMessageLog::CATEGORY_CUSTOM => 'Custom / General',
    ];

    public const PLACEHOLDERS = [
        ['token' => '{patient_name}', 'label' => 'Patient Name'],
        ['token' => '{uhid}', 'label' => 'UHID'],
        ['token' => '{ip_no}', 'label' => 'IP No.'],
        ['token' => '{doctor}', 'label' => 'Consultant Doctor'],
        ['token' => '{diagnosis}', 'label' => 'Diagnosis'],
        ['token' => '{procedure}', 'label' => 'Procedure'],
        ['token' => '{follow_up}', 'label' => 'Follow-Up Advice'],
    ];

    protected $fillable = [
        'name',
        'slug',
        'category',
        'body',
        'description',
        'is_active',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'whatsapp-template';
        $base = substr($base, 0, 120);
        $slug = $base;
        $counter = 2;

        while (
            static::query()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = substr($base, 0, 110) . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * @return array<string, mixed>
     */
    public function toFrontendArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'category' => $this->category,
            'category_label' => self::CATEGORY_LABELS[$this->category] ?? 'Custom / General',
            'body' => $this->body,
            'description' => $this->description ?? '',
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
