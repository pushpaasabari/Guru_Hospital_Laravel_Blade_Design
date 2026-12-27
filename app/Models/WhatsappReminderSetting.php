<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappReminderSetting extends Model
{
    public const DEFAULT_SEND_TIME = '09:00';
    public const DEFAULT_DELAY_MS = 6000;

    protected $fillable = [
        'enabled',
        'send_time',
        'timezone',
        'send_review',
        'send_suture_removal',
        'send_stent_removal',
        'delay_ms',
        'last_run_date',
        'last_run_at',
        'last_summary',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'send_review' => 'boolean',
            'send_suture_removal' => 'boolean',
            'send_stent_removal' => 'boolean',
            'delay_ms' => 'integer',
            'last_run_date' => 'date:Y-m-d',
            'last_run_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        $existing = static::query()->first();
        if ($existing) {
            return $existing;
        }

        return static::create([
            'enabled' => true,
            'send_time' => self::DEFAULT_SEND_TIME,
            'timezone' => (string) (config('app.timezone') ?: 'Asia/Kolkata'),
            'send_review' => true,
            'send_suture_removal' => true,
            'send_stent_removal' => true,
            'delay_ms' => self::DEFAULT_DELAY_MS,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toFrontendArray(): array
    {
        return [
            'enabled' => (bool) $this->enabled,
            'send_time' => (string) ($this->send_time ?: self::DEFAULT_SEND_TIME),
            'timezone' => (string) ($this->timezone ?: (config('app.timezone') ?: 'Asia/Kolkata')),
            'send_review' => (bool) $this->send_review,
            'send_suture_removal' => (bool) $this->send_suture_removal,
            'send_stent_removal' => (bool) $this->send_stent_removal,
            'delay_ms' => max(2000, min(15000, (int) ($this->delay_ms ?: self::DEFAULT_DELAY_MS))),
            'last_run_date' => $this->last_run_date?->format('Y-m-d'),
            'last_run_at' => $this->last_run_at?->toIso8601String(),
            'last_summary' => $this->last_summary,
        ];
    }
}
