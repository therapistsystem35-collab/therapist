<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use Illuminate\Database\Eloquent\Model;

final class MonthlyNeglectedCasesReportDelivery extends Model
{
    protected $fillable = [
        'therapist_user_id',
        'report_month',
        'status',
        'started_at',
        'sent_at',
        'failed_at',
        'failure_type',
    ];

    protected function casts(): array
    {
        return [
            'report_month' => 'date',
            'started_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
