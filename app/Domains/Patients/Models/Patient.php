<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Interface\Services\IPatientBookingCodeGenerator;
use App\Domains\Patients\Relations\PatientInjuriesRelation;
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

    /**
     * Every new file gets its booking code (HUS-90), whoever creates it: the therapist, the admin, an
     * accepted booking, a seeder or a factory. A code set by the caller is kept.
     */
    protected static function booted(): void
    {
        static::creating(static function (Patient $patient): void {
            if (blank($patient->booking_code) && $patient->therapist_id !== null) {
                $patient->booking_code = app(IPatientBookingCodeGenerator::class)->generateFor((int) $patient->therapist_id);
            }
        });
    }

    /**
     * The booking code is a secret the patient types to book: never in array or JSON output (logs, audit
     * payloads, API dumps). Resources that show it name it explicitly.
     *
     * @var list<string>
     */
    protected $hidden = ['booking_code'];

    protected $fillable = [
        'user_id',
        'therapist_id',
        'file_no',
        'mother_name',
        'father_name',
        'family_tel',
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
        'is_clinic_patient',
        'is_private_patient',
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
        'referral_medication',
        'sleep_pattern',
        'activities_personal',
        'activities_work',
        'activities_leisure',
        'activities_devices',
        'panel_theme',
        'is_pinned',
        'pinned_position',
        'appointment_reminders_enabled',
        'appointment_reminders_disabled_by',
    ];

    protected function casts(): array
    {
        return [
            'referred_date' => 'date',
            'first_visit_date' => 'date',
            'nb_children' => 'integer',
            'is_clinic_patient' => 'boolean',
            'is_private_patient' => 'boolean',
            'is_pinned' => 'boolean',
            'pinned_position' => 'integer',
            'appointment_reminders_enabled' => 'boolean',
            'family_tel' => 'encrypted',
            'diagnosis' => 'encrypted',
            'clinical_note' => 'encrypted',
            'note' => 'encrypted',
            'pmh' => 'encrypted',
            'family_history' => 'encrypted',
            'referral_medication' => 'encrypted',
            'sleep_pattern' => 'encrypted',
            'emergency_contact_name' => 'encrypted',
            'emergency_contact_relation' => 'encrypted',
            'insurance_provider' => 'encrypted',
            'insurance_holder_name' => 'encrypted',
            'insurance_phone' => 'encrypted',
            'is_active' => 'boolean',
            'reports_access_status' => PatientReportsAccessStatus::class,
            'pending_since' => 'datetime',
            'care_team_notice_dismissed_at' => 'datetime',
        ];
    }

    public function guardianLinks(): HasMany
    {
        return $this->hasMany(GuardianPatient::class, 'patient_id');
    }

    /**
     * Full display name via the linked user account.
     */
    public function fullName(): string
    {
        return $this->user?->fullName() ?? '';
    }

    public function getAgeAttribute(): int
    {
        return $this->user?->date_of_birth
            ? Carbon::parse($this->user->date_of_birth)->age
            : 0;
    }

    public function getPhoneAttribute(): ?string
    {
        return $this->user?->phone;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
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
        /** @var PatientInjuriesRelation $relation */
        $relation = $this->newPatientInjuriesRelation();

        // Hydrated parent (lazy load / instance query): bind concrete therapist.
        // Eager-load bootstrap uses newInstance() with null attributes — skip
        // here; PatientInjuriesRelation::addEagerConstraints scopes pairs.
        if ($this->therapist_id !== null) {
            $relation->where(
                $relation->getRelated()->getTable().'.therapist_id',
                (int) $this->therapist_id,
            );
        }

        return $relation;
    }

    private function newPatientInjuriesRelation(): PatientInjuriesRelation
    {
        $instance = $this->newRelatedInstance(Injury::class);

        return new PatientInjuriesRelation(
            $instance->newQuery(),
            $this,
            $instance->getTable().'.user_id',
            'user_id',
        );
    }
}
