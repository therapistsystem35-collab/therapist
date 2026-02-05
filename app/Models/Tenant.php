<?php

namespace App\Models;

use App\Models\Physio\MedicalAssessment;
use App\Models\Physio\MedicalFile;
use App\Models\Physio\MedicalHistory;
use App\Models\Physio\MedicationsHistory;
use App\Models\Physio\Lifestyle;
use App\Models\Physio\PatientProgress;
use App\Models\Physio\PhysioCase;
use App\Models\Physio\PhysicalHealthStatus;
use App\Models\Physio\PreviousRehabilitation;
use App\Models\Physio\PsychologicalHealth;
use App\Models\Physio\ScreeningTest;
use App\Models\Physio\Session;
use App\Models\Physio\SocialResources;
use App\Models\Physio\SurgicalHistory;
use App\Models\Physio\TreatmentPlan;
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
