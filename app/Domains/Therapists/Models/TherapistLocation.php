<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Users\Models\User;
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
        'maps_url',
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

    public function formattedReminderLocationLine(): string
    {
        $address = trim((string) ($this->address ?? ''));
        $mapsUrl = trim((string) ($this->maps_url ?? ''));

        if ($address !== '' && $mapsUrl !== '') {
            return $address.' — '.$mapsUrl;
        }

        if ($mapsUrl !== '') {
            return $mapsUrl;
        }

        return $address !== '' ? $address : 'Clinic location';
    }

    public function reminderContactPhoneLine(?User $therapistUser): string
    {
        $locationPhone = trim((string) ($this->phone ?? ''));

        if ($locationPhone !== '') {
            return $locationPhone;
        }

        $therapistPhone = trim((string) ($therapistUser?->phone ?? ''));

        if ($therapistPhone !== '') {
            return $therapistPhone;
        }

        return 'Contact your clinic';
    }
}
