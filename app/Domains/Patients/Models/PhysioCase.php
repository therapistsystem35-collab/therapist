<?php

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PhysioCase extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'patient_id',
        'diagnosis',
        'diagnosis_notes',
        'case_status',
        'opened_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'date',
            'closed_at' => 'date',
        ];
    }

    // Relationships
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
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
