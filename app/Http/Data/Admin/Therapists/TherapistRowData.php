<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Support\SubscriptionPlanState;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Presenters\AdminTherapistSubscriptionBadge;
use Illuminate\Support\Carbon;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A therapist in the admin list (by therapist profile id). */
#[MapOutputName(SnakeCaseMapper::class)]
final class TherapistRowData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $initials,
        public string $type,
        public string $phoneDisplay,
        public string $email,
        public BadgeData $subscription,
        public PlanStateData $planState,
        public bool $isActive,
    ) {}

    public static function forProfile(TherapistProfile $profile): self
    {
        $user = $profile->user;

        return new self(
            id: EncryptedId::encode((int) $profile->id),
            name: $user->fullName(),
            initials: $user->initials(),
            type: $profile->type->value,
            phoneDisplay: app(PhoneDisplayFormatter::class)->format($user->phone, ''),
            email: (string) ($user->email ?? ''),
            subscription: BadgeData::from(AdminTherapistSubscriptionBadge::for($profile, $user->subscriptions->first())),
            planState: PlanStateData::from(SubscriptionPlanState::of(
                $profile->subscription_ends_at === null ? null : Carbon::instance($profile->subscription_ends_at),
                $user->subscriptions->whereNotNull('plan_id')->sortByDesc('id')->first()?->status === SubscriptionStatus::Cancelled,
            )),
            isActive: (bool) $user->is_active,
        );
    }
}
