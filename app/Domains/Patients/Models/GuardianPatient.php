<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class GuardianPatient extends Model
{
    /** @use HasFactory<\Database\Factories\GuardianPatientFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\GuardianPatientFactory
    {
        return \Database\Factories\GuardianPatientFactory::new();
    }

    protected $fillable = [
        'guardian_user_id',
        'patient_id',
        'relationship',
        'revoked_at',
        'revoked_by_user_id',
        'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
            'revoked_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function markRevoked(int $actorUserId, string $reason, ?Carbon $revokedAt = null): bool
    {
        if ($this->isRevoked()) {
            return false;
        }

        return $this->forceFill([
            'revoked_at' => $revokedAt ?? now(),
            'revoked_by_user_id' => $actorUserId,
            'revocation_reason' => $reason,
        ])->save();
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /** @return BelongsTo<User, $this> */
    public function guardianUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guardian_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function revokedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }
}
