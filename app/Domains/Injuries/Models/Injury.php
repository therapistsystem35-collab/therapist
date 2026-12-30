<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Models;

use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Users\Models\User;
use Database\Factories\InjuryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Injury extends Model
{
    /** @use HasFactory<InjuryFactory> */
    use HasFactory;

    protected static function newFactory(): InjuryFactory
    {
        return InjuryFactory::new();
    }

    protected $fillable = [
        'user_id',
        'therapist_id',
        'title',
        'referred_by_dr',
        'date_of_referral',
        'chief_complaint',
        'past_medical_history',
        'general_health_status',
        'referral_diagnosis',
        'family_history',
        'referral_medication',
        'activities_personal',
        'activities_work',
        'activities_leisure',
        'activities_devices',
        'diagnose',
        'injury_type',
        'body_area',
        'severity',
        'cause',
        'injury_date',
        'end_date',
        'status',
        'notes',
        'discharge_summary',
        'report_generated_at',
        'report_email_delivery_token',
        'report_email_queued_at',
        'report_emailed_at',
    ];

    protected function casts(): array
    {
        return [
            'injury_date' => 'date',
            'end_date' => 'date',
            'date_of_referral' => 'date',
            'report_generated_at' => 'datetime',
            'report_email_queued_at' => 'datetime',
            'report_emailed_at' => 'datetime',
            'chief_complaint' => 'encrypted',
            'past_medical_history' => 'encrypted',
            'general_health_status' => 'encrypted',
            'referral_diagnosis' => 'encrypted',
            'family_history' => 'encrypted',
            'referral_medication' => 'encrypted',
            'activities_personal' => 'encrypted',
            'activities_work' => 'encrypted',
            'activities_leisure' => 'encrypted',
            'activities_devices' => 'encrypted',
            'diagnose' => 'encrypted',
            'notes' => 'encrypted',
            'cause' => 'encrypted',
            'discharge_summary' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'user_id', 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return HasMany<FormEntry, $this> */
    public function formEntries(): HasMany
    {
        return $this->hasMany(FormEntry::class);
    }

    /** @return HasMany<WorkoutSession, $this> */
    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class);
    }

    /** @return HasMany<InjuryDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(InjuryDocument::class);
    }

    /** @return HasMany<InjuryLifestyle, $this> */
    public function lifestyles(): HasMany
    {
        return $this->hasMany(InjuryLifestyle::class);
    }

    /** @return HasMany<InjuryPsychological, $this> */
    public function psychologicalRecords(): HasMany
    {
        return $this->hasMany(InjuryPsychological::class);
    }

    /** @return HasMany<PainPoint, $this> */
    public function painPoints(): HasMany
    {
        return $this->hasMany(PainPoint::class);
    }

    /** @return HasMany<IsncsciExam, $this> */
    public function isncsciExams(): HasMany
    {
        return $this->hasMany(IsncsciExam::class);
    }

    /** @return HasMany<IcfChart, $this> */
    public function icfCharts(): HasMany
    {
        return $this->hasMany(IcfChart::class);
    }

    public function hasReport(): bool
    {
        return $this->report_generated_at !== null;
    }
}
