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
        'state_captured',
        'complimentary',
        'in_grace',
        'expiring_7',
        'expiring_30',
        'cancelled',
        'seen',
        'new_patients',
        'cases_opened',
        'sessions_confirmed',
        'sessions_auto',
        'sessions_missed',
        'sessions_cancelled',
        'wa_sent',
        'wa_delivered',
        'wa_failed',
        'wa_by_template',
        'ai_requests',
        'ai_failed',
        'ai_tokens',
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
            'wa_by_template' => 'array',
            'state_captured' => 'boolean',
            'complimentary' => 'boolean',
            'in_grace' => 'boolean',
            'expiring_7' => 'boolean',
            'expiring_30' => 'boolean',
            'cancelled' => 'boolean',
            'seen' => 'boolean',
            'new_patients' => 'integer',
            'cases_opened' => 'integer',
            'sessions_confirmed' => 'integer',
            'sessions_auto' => 'integer',
            'sessions_missed' => 'integer',
            'sessions_cancelled' => 'integer',
            'wa_sent' => 'integer',
            'wa_delivered' => 'integer',
            'wa_failed' => 'integer',
            'ai_requests' => 'integer',
            'ai_failed' => 'integer',
            'ai_tokens' => 'integer',
        ];
    }
}
