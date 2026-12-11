<?php

namespace App\Models;

use App\Http\Controllers\ChatController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatMessage extends Model
{
    protected $fillable = [
        'conversation_id',
        'sender_id',
        'body',
    ];

    protected static function booted(): void
    {
        $invalidate = static function (ChatMessage $message): void {
            $userIds = ChatParticipant::query()
                ->where('conversation_id', $message->conversation_id)
                ->pluck('user_id');
            ChatController::forgetUnreadCacheForUsers($userIds);
        };

        static::saved($invalidate);
        static::deleted($invalidate);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ChatAttachment::class, 'message_id');
    }
}
