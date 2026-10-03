<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Interface\Support\IClinicLocationLinkResolver;
use App\Domains\Users\Models\User;
use Database\Factories\TherapistLocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TherapistLocation extends Model
{
    /** @use HasFactory<TherapistLocationFactory> */
    use HasFactory;

    use SoftDeletes;

    // Explicit resolution: the model lives under App\Domains, so Laravel's
    // convention-based factory discovery cannot find Database\Factories.
    protected static function newFactory(): TherapistLocationFactory
    {
        return TherapistLocationFactory::new();
    }

    protected $fillable = [
        'therapist_profile_id',
        'name',
        'address',
        'phone',
        'maps_url',
        'latitude',
        'longitude',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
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
        return app(IClinicLocationLinkResolver::class)->reminderLocationLine($this);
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
