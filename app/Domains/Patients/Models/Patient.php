<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    /** @use HasFactory<\Database\Factories\PatientFactory> */
    use HasFactory, SoftDeletes;

    protected static function newFactory(): \Database\Factories\PatientFactory
    {
        return \Database\Factories\PatientFactory::new();
    }

    protected $fillable = [
        'user_id',
        'therapist_id',
        'file_no',
        'mother_name',
        'father_name',
        'nationality',
        'family_tel',
        'address',
        'profession',
        'educational_level',
        'marital_status',
        'nb_children',
        'reffered_by',
        'referred_date',
        'diagnosis',
        'first_visit_date',
        'note',
        'blood_type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'referred_date' => 'date',
            'first_visit_date' => 'date',
            'nb_children' => 'integer',
            'family_tel' => 'encrypted',
            'address' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(TherapistProfile::class, 'therapist_id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(AppointmentSchedule::class, 'user_id', 'user_id');
    }

    public function medicalHistory(): HasMany
    {
        return $this->hasMany(MedicalHistory::class, 'user_id', 'user_id');
    }

    public function medicationHistory(): HasMany
    {
        return $this->hasMany(MedicationHistory::class, 'user_id', 'user_id');
    }

    public function surgicalHistory(): HasMany
    {
        return $this->hasMany(SurgicalHistory::class, 'user_id', 'user_id');
    }

    public function previousRehabilation(): HasMany
    {
        return $this->hasMany(PreviousRehabilation::class, 'user_id', 'user_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PatientDocument::class, 'user_id', 'user_id');
    }

    public function injuries(): HasMany
    {
        return $this->hasMany(Injury::class, 'user_id', 'user_id');
    }

    public function fullName(): string
    {
        return trim(implode(' ', array_filter([
            $this->user?->first_name,
            $this->user?->middle_name,
            $this->user?->last_name,
        ])));
    }

    public function initials(): string
    {
        return strtoupper(
            substr($this->user?->first_name ?? '', 0, 1).
            substr($this->user?->last_name ?? '', 0, 1)
        );
    }

    public function getAgeAttribute(): int
    {
        $dateOfBirth = $this->user?->date_of_birth;

        if ($dateOfBirth === null) {
            return 0;
        }

        return Carbon::parse($dateOfBirth)->age;
    }

    public function getPhoneAttribute(): ?string
    {
        return $this->user?->phone;
    }

    /**
     * A patient is considered active if the therapist has not manually
     * deactivated them AND they have at least one case with
     * `injuries.status = 'active'`. Manual deactivation always wins.
     *
     * The injuries relationship is scoped through `user_id` (not
     * `patient_id`) — the `injuries` table never carries `patient_id`.
     *
     * This is a computed attribute. It is never persisted. The dashboard
     * counter and the inactivity background job MUST query the raw
     * `is_active` column instead (single indexed scan, fast at scale).
     */
    public function getIsEffectivelyActiveAttribute(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $this->injuries()
            ->where('status', 'active')
            ->exists();
    }
}
