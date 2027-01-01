<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FamilyWelfareMonthlyReport extends Model
{
    protected $fillable = [
        'report_month',
        'institution_name',
        'overrides',
        'remarks',
        'updated_by',
    ];

    protected $casts = [
        'overrides' => 'array',
    ];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
