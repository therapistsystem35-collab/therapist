<?php

declare(strict_types=1);

namespace App\Domains\Users\Models;

use App\Core\Auth\Models\Session;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Models\Reminder;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Patients\Models\GuardianPatient;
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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements FilamentUser, HasName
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
        'locked_until',
        'blocked_at',
        'date_of_birth',
        'gender',
        'nationality',
        'blood_type',
        'address',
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
            'portal_enabled_at' => 'datetime',
            'account_claimed_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'otp_attempts' => 'integer',
            'blocked_at' => 'datetime',
            'locked_until' => 'datetime',
            'login_attempts' => 'integer',
            'last_login_at' => 'datetime',
            'date_of_birth' => 'date',
            'address' => 'encrypted',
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

    public function assignRole(UserRole $role): self
    {
        $this->forceFill(['role' => $role])->save();

        return $this;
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
     * Whether the account has a user- or admin-chosen login password (not the random
     * placeholder issued before activation). Used for admin read-only password display.
     */
    public function hasKnownPassword(): bool
    {
        if ($this->hasClaimedAccount()) {
            return true;
        }

        if ($this->wasProvisionedWithAdminPassword()) {
            return true;
        }

        return AccountActivationToken::query()
            ->where('user_id', $this->id)
            ->whereNotNull('consumed_at')
            ->exists();
    }

    /**
     * Admin set the password on create and sent login-ready WhatsApp (no activation token issued).
     */
    public function wasProvisionedWithAdminPassword(): bool
    {
        if ($this->hasClaimedAccount() || $this->portal_enabled_at === null) {
            return false;
        }

        return ! AccountActivationToken::query()
            ->where('user_id', $this->id)
            ->exists();
    }

    /**
     * Whether an unconsumed activation token exists (token-path onboarding only).
     */
    public function hasPendingActivationToken(): bool
    {
        return AccountActivationToken::query()
            ->where('user_id', $this->id)
            ->whereNull('consumed_at')
            ->exists();
    }

    public function canReceiveActivationResend(): bool
    {
        if ($this->hasClaimedAccount()) {
            return false;
        }

        return $this->hasPendingActivationToken();
    }

    /**
     * Password recovery is only for accounts that completed initial onboarding
     * (first login or consumed activation token), or admin-password provisioning
     * (login-ready WhatsApp, no activation token). Unactivated token-path accounts
     * must use the original activation WhatsApp instead.
     */
    public function canRequestPasswordReset(): bool
    {
        if ($this->role === UserRole::Admin) {
            return true;
        }

        if ($this->account_claimed_at !== null) {
            return true;
        }

        if ($this->wasProvisionedWithAdminPassword()) {
            return true;
        }

        if ($this->role === UserRole::Therapist) {
            return false;
        }

        return AccountActivationToken::query()
            ->where('user_id', $this->id)
            ->whereNotNull('consumed_at')
            ->exists();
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
            'admin'   => $this->isAdmin() && (bool) $this->is_active,
            'physio'  => $this->isPhysioTherapist()
                && (bool) $this->is_active,
            'patient' => $this->isPatient() && (bool) $this->is_active,
            default   => false,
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

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class);
    }

    public function dependentLinks(): HasMany
    {
        return $this->hasMany(GuardianPatient::class, 'guardian_user_id');
    }

    public function sentNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'from_user_id');
    }

    public function receivedNotifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'to_user_id');
    }

    public function uploadedPatientDocuments(): HasMany
    {
        return $this->hasMany(PatientDocument::class, 'uploaded_by');
    }

    public function templates(): HasMany
    {
        return $this->hasMany(Template::class, 'user_id');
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
