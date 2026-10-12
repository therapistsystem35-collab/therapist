<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Models;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use Illuminate\Database\Eloquent\Model;

class TherapistLead extends Model
{
    protected $fillable = [
        'name',
        'phone',
        'phone_digits',
        'status',
        'notes',
        'follow_up_date',
        'last_contacted_at',
        'source',
        'converted_user_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => TherapistLeadStatus::class,
            'source' => TherapistLeadSource::class,
            'follow_up_date' => 'date',
            'last_contacted_at' => 'immutable_datetime',
        ];
    }
}
