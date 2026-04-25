<?php

namespace App\Domains\Users\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->role === 'admin') {
                $user->type = null;
            }
            if ($user->role === 'therapist') {
                if ($user->type === null || $user->type === '') {
                    throw new \InvalidArgumentException('Therapist users must have a type.');
                }
                $allowed = self::allowedTherapistTypes();
                if (! in_array($user->type, $allowed, true)) {
                    throw new \InvalidArgumentException('Invalid therapist type. Allowed: '.implode(', ', $allowed));
                }
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'password',
        'role',
        'type',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Allowed roles (from config for future-proofing).
     *
     * @return list<string>
     */
    public static function allowedRoles(): array
    {
        return config('therapist.roles', ['admin', 'therapist']);
    }

    /**
     * Allowed therapist types (from config for future-proofing).
     *
     * @return list<string>
     */
    public static function allowedTherapistTypes(): array
    {
        return config('therapist.therapist_types', ['physio']);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isTherapist(): bool
    {
        return $this->role === 'therapist';
    }

    /**
     * Whether this user is a therapist of the given type (e.g. physio).
     */
    public function isTherapistType(string $type): bool
    {
        return $this->role === 'therapist' && $this->type === $type;
    }

    /**
     * Therapist type (null for admin).
     */
    public function getTherapistType(): ?string
    {
        return $this->isTherapist() ? $this->type : null;
    }

    // Relationships
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }
}
