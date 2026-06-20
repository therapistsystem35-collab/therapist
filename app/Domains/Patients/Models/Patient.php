<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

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
        'clinical_note',
        'blood_type',
        'emergency_contact_name',
        'emergency_contact_relation',
        'workplace',
        'work_phone',
        'insurance_provider',
        'insurance_holder_name',
        'insurance_phone',
        'pmh',
        'family_history',
        'general_health_status',
        'activities_personal',
        'activities_work',
        'activities_devices',
    ];

    protected function casts(): array
    {
        return [
            'referred_date' => 'date',
            'first_visit_date' => 'date',
            'nb_children' => 'integer',
            'family_tel' => 'encrypted',
            'address' => 'encrypted',
            'reports_access_status' => PatientReportsAccessStatus::class,
            'pending_since' => 'datetime',
        ];
    }

    public function guardianLinks(): HasMany
    {
        return $this->hasMany(GuardianPatient::class, 'patient_id');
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
        return $this->hasMany(AppointmentSchedule::class, 'patient_id');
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
        $relation = $this->hasMany(Injury::class, 'user_id', 'user_id');

        if ($this->exists && $this->therapist_id !== null) {
            $therapistUserId = (int) TherapistProfile::query()
                ->where('id', $this->therapist_id)
                ->value('user_id');

            if ($therapistUserId > 0) {
                return $relation->where('injuries.therapist_id', $therapistUserId);
            }
        }

        return $relation->whereColumn(
            'injuries.therapist_id',
            DB::raw('(SELECT user_id FROM therapist_profiles WHERE therapist_profiles.id = patients.therapist_id LIMIT 1)'),
        );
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
     * Computed status — derived from open cases.
     * Active  = at least one injury with status 'active'
     * Inactive = no injuries, or all injuries closed / on_hold
     *
     * Never stored. Never manually set by therapist.
     */
    public function getIsActiveAttribute(): bool
    {
        return $this->injuries()->where('status', 'active')->exists();
    }
}
