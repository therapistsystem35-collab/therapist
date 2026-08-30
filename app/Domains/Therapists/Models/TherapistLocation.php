<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TherapistLocation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'therapist_profile_id',
        'name',
        'address',
        'phone',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function therapistProfile(): BelongsTo
    {
        return $this->belongsTo(TherapistProfile::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(AppointmentSchedule::class, 'therapist_location_id');
    }
}
