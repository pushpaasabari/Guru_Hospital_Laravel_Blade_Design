<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    public const STATUSES = [
        'present',
        'absent',
        'half_day',
        'leave',
        'night_duty',
        'on_duty',
    ];

    protected $fillable = [
        'staff_member_id',
        'attendance_date',
        'status',
        'shift',
        'check_in_time',
        'check_out_time',
        'notes',
        'marked_by',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date:Y-m-d',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(StaffAttendanceMember::class, 'staff_member_id');
    }

    public function marker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
