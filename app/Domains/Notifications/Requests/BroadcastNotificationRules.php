<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Requests;

use App\Domains\Notifications\Enums\BroadcastAudience;
use Illuminate\Validation\Rule;

/**
 * Broadcast constraints for the admin JSON API (flat `title`, `message`, `user_ids`, `plan_id`).
 */
final class BroadcastNotificationRules
{
    public const string AUDIENCE_REQUIRED = 'Choose an audience.';

    public const string TITLE_REQUIRED = 'Enter a title.';

    public const string MESSAGE_REQUIRED = 'Enter a message.';

    public const string USERS_REQUIRED = 'Select at least one user.';

    public const string PLAN_REQUIRED = 'Select a subscription plan.';

    public const string PLAN_INVALID = 'Selected plan is invalid.';

    /**
     * @return array<int, mixed>
     */
    public static function audience(): array
    {
        return ['required', 'string', Rule::enum(BroadcastAudience::class)];
    }

    /**
     * The audience alone: read first, because the other rules depend on it.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function audienceField(): array
    {
        return ['audience' => self::audience()];
    }

    /**
     * @return array<string, string>
     */
    public static function audienceMessages(): array
    {
        return ['audience.required' => self::AUDIENCE_REQUIRED];
    }

    /**
     * The recipient search of the specific-user audience.
     *
     * @return array<string, list<string>>
     */
    public static function users(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'exclude' => ['sometimes', 'array', 'max:50'],
            'exclude.*' => ['string'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function title(): array
    {
        return ['required', 'string', 'min:1', 'max:200'];
    }

    /**
     * @return list<string>
     */
    public static function message(): array
    {
        return ['required', 'string', 'min:1', 'max:5000'];
    }

    /**
     * @return array<string, mixed>
     */
    public static function api(BroadcastAudience $audience): array
    {
        return [
            'title' => self::title(),
            'message' => self::message(),
            'user_ids' => [
                Rule::requiredIf($audience === BroadcastAudience::SpecificUser),
                'array',
                Rule::when($audience === BroadcastAudience::SpecificUser, ['min:1']),
            ],
            'user_ids.*' => ['string'],
            'plan_id' => [
                Rule::requiredIf($audience === BroadcastAudience::TherapistsByPlan),
                'nullable',
                'string',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function apiMessages(): array
    {
        return [
            'audience.required' => self::AUDIENCE_REQUIRED,
            'title.required' => self::TITLE_REQUIRED,
            'message.required' => self::MESSAGE_REQUIRED,
            'user_ids.required' => self::USERS_REQUIRED,
            'user_ids.min' => self::USERS_REQUIRED,
            'plan_id.required' => self::PLAN_REQUIRED,
        ];
    }
}
