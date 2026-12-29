<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\History;

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One move of a therapist's subscription end date: who or what, from when to when, and why. */
final class EndDateChange extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'subscription_end_date_changes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['old_ends_at' => 'datetime', 'new_ends_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return list<array<string, string|null>> The latest changes of one therapist, newest first. */
    public static function recentFor(int $therapistUserId, int $limit = 50): array
    {
        return self::query()
            ->with(['actor', 'payment'])
            ->where('therapist_user_id', $therapistUserId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(static fn (self $change): array => [
                'changed_at' => $change->created_at?->format('Y-m-d H:i'),
                'old_ends_at' => $change->old_ends_at?->format('Y-m-d H:i'),
                'new_ends_at' => $change->new_ends_at?->format('Y-m-d H:i'),
                'reason' => (string) $change->reason,
                'by' => $change->actor === null ? null : trim($change->actor->first_name.' '.$change->actor->last_name),
                'reference' => $change->payment?->transaction_id,
            ])
            ->all();
    }
}
