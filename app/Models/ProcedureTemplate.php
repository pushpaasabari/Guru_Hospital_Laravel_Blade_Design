<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ProcedureTemplate extends Model
{
    use HasFactory;

    public const ACTIVE_CACHE_KEY = 'procedure_templates.active.v1';

    public const DEFAULT_CATEGORIES = [
        'Obstetrics & Gynaecology',
        'Urology & Endourology',
        'General & Laparoscopic Surgery',
        'Orthopaedics',
    ];

    protected $table = 'procedure_templates';

    protected $fillable = [
        'slug',
        'category',
        'name',
        'procedure_name',
        'procedure_done',
        'incision',
        'findings',
        'complications',
        'specimen',
        'drain',
        'anesthesia_type',
        'has_stent',
        'follow_up_days',
        'review_days',
        'suture_removal_days',
        'stent_removal_days',
        'blood_loss_ml',
        'icd_code',
        'procedure_note',
        'is_active',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'has_stent' => 'boolean',
            'follow_up_days' => 'integer',
            'review_days' => 'integer',
            'suture_removal_days' => 'integer',
            'stent_removal_days' => 'integer',
            'blood_loss_ml' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::ACTIVE_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::ACTIVE_CACHE_KEY));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    /**
     * Retrieve cached active templates formatted for Stage 3 Surgery & Delivery UI.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function cachedActive(): array
    {
        return Cache::remember(
            self::ACTIVE_CACHE_KEY,
            now()->addHours(12),
            function (): array {
                /** @var EloquentCollection<int, self> $items */
                $items = static::active()->get();

                return $items->map(fn (self $tpl) => $tpl->toFrontendArray())->values()->all();
            }
        );
    }

    /**
     * Format template row consistently for Inertia props & Surgery Stage 3.
     *
     * @return array<string, mixed>
     */
    public function toFrontendArray(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'key' => $this->slug ?: (string) $this->id,
            'category' => (string) $this->category,
            'name' => (string) $this->name,
            'procedureName' => (string) $this->procedure_name,
            'procedureDone' => (string) ($this->procedure_done ?? ''),
            'incision' => (string) ($this->incision ?? ''),
            'findings' => (string) ($this->findings ?? ''),
            'complications' => (string) ($this->complications ?? ''),
            'specimen' => (string) ($this->specimen ?? ''),
            'drain' => (string) ($this->drain ?? ''),
            'anesthesiaType' => (string) ($this->anesthesia_type ?? ''),
            'hasStent' => (bool) $this->has_stent,
            'followUpDays' => $this->follow_up_days !== null ? (int) $this->follow_up_days : null,
            'reviewDays' => $this->review_days !== null ? (int) $this->review_days : null,
            'sutureRemovalDays' => $this->suture_removal_days !== null ? (int) $this->suture_removal_days : null,
            'stentRemovalDays' => $this->stent_removal_days !== null ? (int) $this->stent_removal_days : null,
            'bloodLossMl' => $this->blood_loss_ml !== null ? (int) $this->blood_loss_ml : null,
            'icdCode' => (string) ($this->icd_code ?? ''),
            'procedureNote' => (string) $this->procedure_note,
            'isActive' => (bool) $this->is_active,
            'sortOrder' => (int) $this->sort_order,
            'updatedAt' => $this->updated_at?->format('d.m.Y'),
        ];
    }

    /**
     * Generate a unique URL-safe slug for newly created templates.
     */
    public static function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug(Str::limit($name, 60, '')) ?: 'procedure-template';
        $candidate = $base;
        $suffix = 2;

        while (
            static::query()
                ->when($ignoreId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
                ->where('slug', $candidate)
                ->exists()
        ) {
            $candidate = Str::limit($base, 70, '') . '-' . $suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Load baseline procedure template rows from database/data/default_procedure_templates.json.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function defaultCatalogRows(): array
    {
        $path = database_path('data/default_procedure_templates.json');
        if (!is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return [];
        }

        $timestamp = now();
        $rows = [];

        foreach (array_values($decoded) as $index => $item) {
            if (!is_array($item) || empty($item['name']) || empty($item['procedureName']) || empty($item['procedureNote'])) {
                continue;
            }

            $rawIncision = isset($item['incision']) ? trim((string) $item['incision']) : '';
            $rawFindings = isset($item['findings']) ? trim((string) $item['findings']) : '';
            $rawComplications = isset($item['complications']) ? trim((string) $item['complications']) : '';
            $rawSpecimen = isset($item['specimen']) ? trim((string) $item['specimen']) : '';
            $rawDrain = isset($item['drain']) ? trim((string) $item['drain']) : '';
            $normalizedNote = trim((string) preg_replace('/\s*\r?\n\s*/', ' ', (string) $item['procedureNote']));

            $rows[] = [
                'slug' => isset($item['id']) ? (string) $item['id'] : null,
                'category' => (string) ($item['category'] ?? 'General & Laparoscopic Surgery'),
                'name' => (string) $item['name'],
                'procedure_name' => (string) $item['procedureName'],
                'procedure_done' => isset($item['procedureDone']) ? (string) $item['procedureDone'] : null,
                'incision' => $rawIncision !== '' ? $rawIncision : null,
                'findings' => $rawFindings !== '' ? $rawFindings : null,
                'complications' => $rawComplications !== '' ? $rawComplications : null,
                'specimen' => $rawSpecimen !== '' ? $rawSpecimen : null,
                'drain' => $rawDrain !== '' ? $rawDrain : null,
                'anesthesia_type' => isset($item['anesthesiaType']) ? (string) $item['anesthesiaType'] : null,
                'has_stent' => (bool) ($item['hasStent'] ?? false),
                'blood_loss_ml' => isset($item['bloodLossMl']) && is_numeric($item['bloodLossMl'])
                    ? (int) $item['bloodLossMl']
                    : null,
                'icd_code' => isset($item['icdCode']) ? (string) $item['icdCode'] : null,
                'procedure_note' => $normalizedNote,
                'is_active' => true,
                'sort_order' => $index + 1,
                'created_by' => null,
                'updated_by' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        return $rows;
    }
}
