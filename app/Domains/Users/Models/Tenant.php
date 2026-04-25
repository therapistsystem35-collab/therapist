<?php

namespace App\Domains\Users\Models;

use App\Domains\Patients\Models\Lifestyle;
use App\Domains\Patients\Models\MedicalAssessment;
use App\Domains\Patients\Models\MedicalFile;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationsHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientProgress;
use App\Domains\Patients\Models\PhysicalHealthStatus;
use App\Domains\Patients\Models\PhysioCase;
use App\Domains\Patients\Models\PreviousRehabilitation;
use App\Domains\Patients\Models\PsychologicalHealth;
use App\Domains\Patients\Models\ScreeningTest;
use App\Domains\Patients\Models\Session;
use App\Domains\Patients\Models\SocialResources;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Models\TreatmentPlan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_name',
        'therapist_type',
        'license_number',
        'license_expiry',
        'subscription_status',
    ];

    protected function casts(): array
    {
        return [
            'license_expiry' => 'date',
        ];
    }

    // Relationships
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class);
    }

    public function physioCases(): HasMany
    {
        return $this->hasMany(PhysioCase::class);
    }

    public function medicalHistory(): HasMany
    {
        return $this->hasMany(MedicalHistory::class);
    }

    public function medicationsHistory(): HasMany
    {
        return $this->hasMany(MedicationsHistory::class);
    }

    public function medicalAssessments(): HasMany
    {
        return $this->hasMany(MedicalAssessment::class);
    }

    public function surgicalHistory(): HasMany
    {
        return $this->hasMany(SurgicalHistory::class);
    }

    public function previousRehabilitation(): HasMany
    {
        return $this->hasMany(PreviousRehabilitation::class);
    }

    public function physicalHealthStatus(): HasMany
    {
        return $this->hasMany(PhysicalHealthStatus::class);
    }

    public function psychologicalHealth(): HasMany
    {
        return $this->hasMany(PsychologicalHealth::class);
    }

    public function socialResources(): HasMany
    {
        return $this->hasMany(SocialResources::class);
    }

    public function lifestyle(): HasMany
    {
        return $this->hasMany(Lifestyle::class);
    }

    public function treatmentPlans(): HasMany
    {
        return $this->hasMany(TreatmentPlan::class);
    }

    public function screeningTests(): HasMany
    {
        return $this->hasMany(ScreeningTest::class);
    }

    public function patientProgress(): HasMany
    {
        return $this->hasMany(PatientProgress::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class);
    }

    public function medicalFiles(): HasMany
    {
        return $this->hasMany(MedicalFile::class);
    }
}
