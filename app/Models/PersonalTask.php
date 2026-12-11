<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class PersonalTask extends Model
{
    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];
    public const STATUSES = ['todo', 'in_progress', 'done'];
    public const CATEGORIES = ['General', 'Clinical', 'Administration', 'Follow-up', 'Personal'];

    protected static function booted(): void
    {
        static::saved(function (PersonalTask $task): void {
            self::forgetPendingCountForUser((int) $task->user_id);
            $originalUserId = (int) $task->getOriginal('user_id');
            if ($originalUserId > 0 && $originalUserId !== (int) $task->user_id) {
                self::forgetPendingCountForUser($originalUserId);
            }
        });

        static::deleted(function (PersonalTask $task): void {
            self::forgetPendingCountForUser((int) $task->user_id);
        });
    }

    public static function pendingCountCacheKey(int $userId): string
    {
        return "guru:user_{$userId}_pending_tasks_count";
    }

    public static function forgetPendingCountForUser(?int $userId): void
    {
        if ($userId && $userId > 0) {
            Cache::forget(self::pendingCountCacheKey($userId));
        }
    }

    public static function pendingCountForUser(int $userId): int
    {
        return (int) Cache::remember(
            self::pendingCountCacheKey($userId),
            now()->addMinutes(10),
            fn () => (int) static::query()
                ->where('user_id', $userId)
                ->whereIn('status', ['todo', 'in_progress'])
                ->count()
        );
    }

    protected $fillable = [
        'user_id',
        'title',
        'description',
        'category',
        'priority',
        'status',
        'due_date',
        'due_time',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
