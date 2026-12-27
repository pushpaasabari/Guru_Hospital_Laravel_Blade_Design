<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ClinicalWorkflowPriority extends Model
{
    public const CACHE_KEY = 'clinical_workflow_priorities.map';

    protected $table = 'clinical_workflow_priorities';

    protected $primaryKey = 'workflow';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'workflow',
        'priority',
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Default priority map preserving the standard Surgery / Clinical Workflow order.
     *
     * @return array<string, int>
     */
    public static function defaults(): array
    {
        $defaults = [];
        foreach (array_values(Admission::WORKFLOWS) as $index => $workflow) {
            $defaults[$workflow] = $index + 1;
        }

        return $defaults;
    }

    /**
     * Retrieve cached workflow => priority map for all configured Surgery / Clinical Workflows.
     *
     * @return array<string, int>
     */
    public static function cachedMap(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHours(12), function (): array {
            $map = self::defaults();

            try {
                if (!Schema::hasTable('clinical_workflow_priorities')) {
                    return $map;
                }

                $rows = static::query()->get(['workflow', 'priority']);
                foreach ($rows as $row) {
                    if (array_key_exists($row->workflow, $map)) {
                        $map[$row->workflow] = (int) $row->priority;
                    }
                }
            } catch (\Throwable) {
                return $map;
            }

            return $map;
        });
    }
}
