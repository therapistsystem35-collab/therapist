<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Models;

use Illuminate\Database\Eloquent\Model;

final class AdminAnalyticsDailySnapshot extends Model
{
    protected $fillable = [
        'snapshot_date',
        'therapist_id',
        'plan_id',
        'active',
        'paying',
        'trial',
        'patients',
        'appointments',
        'reminders_sent',
        'reminders_failed',
        'storage_bytes',
        'revenue_by_currency',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'active' => 'boolean',
            'paying' => 'boolean',
            'trial' => 'boolean',
            'patients' => 'integer',
            'appointments' => 'integer',
            'reminders_sent' => 'integer',
            'reminders_failed' => 'integer',
            'storage_bytes' => 'integer',
            'revenue_by_currency' => 'array',
        ];
    }
}
