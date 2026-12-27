<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappBroadcast extends Model
{
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_RUNNING = 'running';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const DEFAULT_DELAY_MS = 6000;

    protected $attributes = [
        'delay_ms' => self::DEFAULT_DELAY_MS,
    ];

    protected $fillable = [
        'user_id',
        'title',
        'scope',
        'filter_workflow',
        'filter_consultant',
        'filter_from_date',
        'filter_to_date',
        'message_template',
        'attachment_path',
        'attachment_name',
        'attachment_mime',
        'delay_ms',
        'status',
        'scheduled_at',
        'total_recipients',
        'sent_count',
        'failed_count',
        'skipped_count',
        'last_error',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'filter_from_date' => 'date',
            'filter_to_date' => 'date',
            'delay_ms' => 'integer',
            'total_recipients' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
            'skipped_count' => 'integer',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(WhatsappBroadcastRecipient::class);
    }

    public function pendingCount(): int
    {
        return max(0, $this->total_recipients - ($this->sent_count + $this->failed_count + $this->skipped_count));
    }

    public function isImageAttachment(): bool
    {
        $mime = strtolower((string) $this->attachment_mime);
        if (in_array($mime, ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'], true)) {
            return true;
        }

        $ext = strtolower(pathinfo((string) $this->attachment_name, PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
    }
}
