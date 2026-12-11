<?php

namespace App\Models;

use App\Http\Controllers\ChatController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatParticipant extends Model
{
    protected $fillable = [
        'conversation_id',
        'user_id',
        'last_read_at',
        'joined_at',
    ];

    protected static function booted(): void
    {
        static::saved(function (ChatParticipant $participant): void {
            ChatController::forgetUnreadCacheForUsers([(int) $participant->user_id]);
        });

        static::deleted(function (ChatParticipant $participant): void {
            ChatController::forgetUnreadCacheForUsers([(int) $participant->user_id]);
        });
    }

    protected function casts(): array
    {
        return [
            'last_read_at' => 'datetime',
            'joined_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
