<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Models;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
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
        'type',
        'city',
        'region',
        'instagram_handle',
        'email',
        'website',
        'followers',
        'found_at',
        'external_id',
        'import_batch',
    ];

    protected function casts(): array
    {
        return [
            'status' => TherapistLeadStatus::class,
            'source' => TherapistLeadSource::class,
            'type' => TherapistLeadType::class,
            'follow_up_date' => 'date',
            'found_at' => 'date',
            'followers' => 'integer',
            'last_contacted_at' => 'immutable_datetime',
        ];
    }
}
