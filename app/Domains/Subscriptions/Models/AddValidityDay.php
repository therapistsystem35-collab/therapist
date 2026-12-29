<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Models;

use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Database\Factories\AddValidityDayFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AddValidityDay extends Model
{
    use HasFactory;

    protected $table = 'add_validity_days';

    protected static function newFactory(): AddValidityDayFactory
    {
        return AddValidityDayFactory::new();
    }

    protected $fillable = [
        'therapist_id',
        'therapist_profile_id',
        'subscription_id',
        'days',
        'from_date',
        'to_date',
        'notes',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'source' => AddValidityDaySource::class,
            'from_date' => 'datetime',
            'to_date' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }

    /** @return BelongsTo<TherapistProfile, $this> */
    public function therapistProfile(): BelongsTo
    {
        return $this->belongsTo(TherapistProfile::class, 'therapist_profile_id');
    }
}
