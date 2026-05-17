<?php

declare(strict_types=1);

namespace App\Domains\Users\Models;

use App\Core\Auth\Models\Session;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Models\Reminder;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Sessions\Models\SessionDocument;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'phone',
        'password',
        'role',
        'is_active',
        'account_activated',
        'activated_at',
        'login_attempts',
        'locked_until',
        'blocked_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'otp_code',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'account_activated' => 'boolean',
            'activated_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'otp_attempts' => 'integer',
            'blocked_at' => 'datetime',
            'locked_until' => 'datetime',
            'login_attempts' => 'integer',
        ];
    }

    /**
     * @return list<string>
     */
    public static function allowedRoles(): array
    {
        return config('therapist.roles', ['admin', 'therapist', 'patient']);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isTherapist(): bool
    {
        return $this->role === UserRole::Therapist;
    }

    /**
     * Determine whether the account is permanently blocked.
     */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * Determine whether the account is temporarily locked.
     */
    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function isPatient(): bool
    {
        return $this->role === UserRole::Patient;
    }

    /**
     * Physio Filament panel: therapists whose profile type is Physical Therapist.
     */
    public function isPhysioTherapist(): bool
    {
        if ($this->role !== UserRole::Therapist) {
            return false;
        }

        return $this->therapistProfile?->type === TherapistType::PhysicalTherapist;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->isAdmin() && (bool) $this->is_active,
            'physio' => $this->isPhysioTherapist() && (bool) $this->is_active,
            default => false,
        };
    }

    public function getFilamentName(): string
    {
        return $this->fullName();
    }

    public function fullName(): string
    {
        return collect([$this->first_name, $this->middle_name, $this->last_name])
            ->filter()
            ->implode(' ');
    }

    /**
     * Legacy helper kept for middleware naming; only 'physio' is supported and maps to {@see isPhysioTherapist()}.
     */
    public function isTherapistType(string $type): bool
    {
        return $type === 'physio' && $this->isPhysioTherapist();
    }

    public function therapistProfile(): HasOne
    {
        return $this->hasOne(TherapistProfile::class);
    }

    public function patient(): HasOne
    {
        return $this->hasOne(Patient::class);
    }

    public function therapistPatients(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'patient_therapist_visits',
            'therapist_user_id',
            'patient_user_id'
        )->withPivot([
            'first_visited_at',
            'last_visited_at',
            'visits_count',
            'is_active',
            'invite_status',
            'invited_at',
            'note',
        ])->withTimestamps();
    }

    public function patientTherapists(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'patient_therapist_visits',
            'patient_user_id',
            'therapist_user_id'
        )->withPivot([
            'first_visited_at',
            'last_visited_at',
            'visits_count',
            'is_active',
            'invite_status',
            'invited_at',
            'note',
        ])->withTimestamps();
    }

    public function sentNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'from_user_id');
    }

    public function receivedNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'to_user_id');
    }

    public function therapistAppointments(): HasMany
    {
        return $this->hasMany(AppointmentSchedule::class, 'therapist_id');
    }

    public function patientAppointments(): HasMany
    {
        return $this->hasMany(AppointmentSchedule::class, 'user_id');
    }

    public function uploadedPatientDocuments(): HasMany
    {
        return $this->hasMany(PatientDocument::class, 'uploaded_by');
    }

    public function templates(): HasMany
    {
        return $this->hasMany(Template::class, 'therapist_id');
    }

    public function injuries(): HasMany
    {
        return $this->hasMany(Injury::class, 'therapist_id');
    }

    public function patientInjuries(): HasMany
    {
        return $this->hasMany(Injury::class, 'user_id');
    }

    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class, 'therapist_id');
    }

    public function uploadedSessionDocuments(): HasMany
    {
        return $this->hasMany(SessionDocument::class, 'uploaded_by');
    }

    public function uploadedInjuryDocuments(): HasMany
    {
        return $this->hasMany(InjuryDocument::class, 'uploaded_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function systemErrors(): HasMany
    {
        return $this->hasMany(SystemError::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'therapist_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class);
    }

    public function deviceFingerprints(): HasMany
    {
        return $this->hasMany(\App\Core\Auth\Models\DeviceFingerprint::class);
    }

    public function initials(): string
    {
        return collect([$this->first_name, $this->last_name])
            ->filter()
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }
}
