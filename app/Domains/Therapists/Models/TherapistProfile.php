<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Models;

use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TherapistProfile extends Model
{
    /** @use HasFactory<\Database\Factories\TherapistProfileFactory> */
    use HasFactory;

    protected static function newFactory(): \Database\Factories\TherapistProfileFactory
    {
        return \Database\Factories\TherapistProfileFactory::new();
    }

    protected $fillable = [
        'user_id',
        'type',
        'license_nb',
        'clinic_address',
        'storage_quota_mb',
        'storage_used_bytes',
        'currency',
        'subscription_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => \App\Domains\Therapists\Enums\TherapistType::class,
            'subscription_ends_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public function scopeWithLinkedUser($query)
    {
        return $query->whereHas('user');
    }

    public function getPhoneAttribute(): ?string
    {
        return $this->user?->phone;
    }
}
