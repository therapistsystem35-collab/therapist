<?php

declare(strict_types=1);

namespace App\Domains\Users\Models;

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Models\Session;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Models\Reminder;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Sessions\Models\SessionDocument;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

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
        'is_active',
        'portal_enabled_at',
        'account_claimed_at',
        'login_attempts',
        'last_login_at',
        'last_seen_at',
        'locked_until',
        'blocked_at',
        'date_of_birth',
        'gender',
        'nationality',
        'blood_type',
        'address',
        'locale',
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
        'booking_code_hash',
        'booking_code_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'portal_enabled_at' => 'datetime',
            'account_claimed_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'otp_attempts' => 'integer',
            'blocked_at' => 'datetime',
            'locked_until' => 'datetime',
            'login_attempts' => 'integer',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'date_of_birth' => 'date',
            'address' => 'encrypted',
            'booking_code_encrypted' => 'encrypted',
        ];
    }

    /**
     * Stable presence / broadcast member id (string) so multi-tab sockets collapse to one user.
     */
    public function getAuthIdentifierForBroadcasting(): mixed
    {
        return (string) $this->getAuthIdentifier();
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

    public function hasClaimedAccount(): bool
    {
        return $this->account_claimed_at !== null;
    }

    /**
     * Physio panel: therapists whose profile type is Physical Therapist.
     */
    public function isPhysioTherapist(): bool
    {
        if ($this->role !== UserRole::Therapist) {
            return false;
        }

        return $this->therapistProfile?->type === TherapistType::PhysicalTherapist;
    }

    public function canAccessPanel(string $panel): bool
    {
        return match ($panel) {
            'admin' => $this->isAdmin() && (bool) $this->is_active,
            'physio' => $this->isPhysioTherapist()
                && (bool) $this->is_active,
            'patient' => $this->isPatient() && (bool) $this->is_active,
            default => false,
        };
    }

    public function getDisplayName(): string
    {
        return $this->fullName();
    }

    /**
     * Full display name from first, middle, and last name parts.
     */
    public function fullName(): string
    {
        return trim(implode(' ', array_filter(
            array_map(
                static fn (mixed $part): string => trim((string) $part),
                [$this->first_name, $this->middle_name, $this->last_name],
            ),
            static fn (string $part): bool => $part !== '',
        )));
    }

    /**
     * Uppercase initials from first and last name (falls back to "?" when empty).
     */
    public function initials(): string
    {
        $fn = mb_strtoupper(mb_substr(trim((string) $this->first_name), 0, 1));
        $ln = mb_strtoupper(mb_substr(trim((string) $this->last_name), 0, 1));

        return ($fn.$ln) !== '' ? ($fn.$ln) : '?';
    }

    /** @return HasOne<TherapistProfile, $this> */
    public function therapistProfile(): HasOne
    {
        return $this->hasOne(TherapistProfile::class);
    }

    /** @return HasOne<Patient, $this> */
    public function patient(): HasOne
    {
        return $this->hasOne(Patient::class);
    }

    /** @return HasMany<Patient, $this> */
    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class);
    }

    /** @return HasMany<GuardianPatient, $this> */
    public function dependentLinks(): HasMany
    {
        return $this->hasMany(GuardianPatient::class, 'guardian_user_id');
    }

    /** @return HasMany<Notification, $this> */
    public function sentNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'from_user_id');
    }

    /** @return HasMany<Notification, $this> */
    public function receivedNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'to_user_id');
    }

    /** @return HasMany<PatientDocument, $this> */
    public function uploadedPatientDocuments(): HasMany
    {
        return $this->hasMany(PatientDocument::class, 'uploaded_by');
    }

    /** @return HasMany<Template, $this> */
    public function templates(): HasMany
    {
        return $this->hasMany(Template::class, 'user_id');
    }

    /** @return HasMany<Injury, $this> */
    public function injuries(): HasMany
    {
        return $this->hasMany(Injury::class, 'therapist_id');
    }

    /** @return HasMany<Injury, $this> */
    public function patientInjuries(): HasMany
    {
        return $this->hasMany(Injury::class, 'user_id');
    }

    /** @return HasMany<WorkoutSession, $this> */
    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class, 'therapist_id');
    }

    /** @return HasMany<SessionDocument, $this> */
    public function uploadedSessionDocuments(): HasMany
    {
        return $this->hasMany(SessionDocument::class, 'uploaded_by');
    }

    /** @return HasMany<InjuryDocument, $this> */
    public function uploadedInjuryDocuments(): HasMany
    {
        return $this->hasMany(InjuryDocument::class, 'uploaded_by');
    }

    /** @return HasMany<AuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /** @return HasMany<Reminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'therapist_id');
    }

    /** @return HasMany<Session, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class);
    }

    /** @return HasMany<\App\Core\Auth\Models\DeviceFingerprint, $this> */
    public function deviceFingerprints(): HasMany
    {
        return $this->hasMany(\App\Core\Auth\Models\DeviceFingerprint::class);
    }
}
