<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalTask extends Model
{
    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];
    public const STATUSES = ['todo', 'in_progress', 'done'];
    public const CATEGORIES = ['General', 'Clinical', 'Administration', 'Follow-up', 'Personal'];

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
