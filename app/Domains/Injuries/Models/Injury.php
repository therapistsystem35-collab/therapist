<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Models;

use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Injury extends Model
{
    /** @use HasFactory<\Database\Factories\InjuryFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\InjuryFactory
    {
        return \Database\Factories\InjuryFactory::new();
    }

    protected $fillable = [
        'user_id',
        'therapist_id',
        'template_id',
        'title',
        'diagnose',
        'injury_type',
        'body_area',
        'severity',
        'cause',
        'injury_date',
        'end_date',
        'status',
        'notes',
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
            'report_generated_at' => 'datetime',
            'report_email_queued_at' => 'datetime',
            'report_emailed_at' => 'datetime',
            'diagnose' => 'encrypted',
            'notes' => 'encrypted',
            'cause' => 'encrypted',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'user_id', 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function formEntries(): HasMany
    {
        return $this->hasMany(FormEntry::class);
    }

    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(InjuryDocument::class);
    }

    public function physicalAssessments(): HasMany
    {
        return $this->hasMany(InjuryPhysicalAssessment::class);
    }

    public function lifestyles(): HasMany
    {
        return $this->hasMany(InjuryLifestyle::class);
    }

    public function psychologicalRecords(): HasMany
    {
        return $this->hasMany(InjuryPsychological::class);
    }

    public function hasReport(): bool
    {
        return $this->report_generated_at !== null;
    }
}
