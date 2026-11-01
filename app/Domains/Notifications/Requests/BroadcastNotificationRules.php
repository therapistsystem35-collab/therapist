<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Requests;

use App\Domains\Notifications\Enums\BroadcastAudience;
use Illuminate\Validation\Rule;

/**
 * Broadcast constraints shared by the Filament notifications page and the admin JSON API.
 * The two forms use different keys: Livewire nests title under `broadcastData` and
 * selected users under `broadcastSelectedUsers`; the API sends flat `title` and `user_ids`.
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
    public static function livewire(string $audience): array
    {
        return [
            'broadcastData.audience' => self::audience(),
            'broadcastData.title' => self::title(),
            'broadcastData.message' => self::message(),
            'broadcastSelectedUsers' => [
                Rule::requiredIf($audience === BroadcastAudience::SpecificUser->value),
                'array',
                Rule::when($audience === BroadcastAudience::SpecificUser->value, ['min:1']),
            ],
            'broadcastSelectedUsers.*.id' => ['integer', 'min:1'],
            'broadcastData.plan_id' => [
                Rule::requiredIf($audience === BroadcastAudience::TherapistsByPlan->value),
                'nullable',
                'integer',
                'exists:subscription_plans,id',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function livewireMessages(): array
    {
        return [
            'broadcastData.audience.required' => self::AUDIENCE_REQUIRED,
            'broadcastData.title.required' => self::TITLE_REQUIRED,
            'broadcastData.message.required' => self::MESSAGE_REQUIRED,
            'broadcastSelectedUsers.required' => self::USERS_REQUIRED,
            'broadcastSelectedUsers.min' => self::USERS_REQUIRED,
            'broadcastData.plan_id.required' => self::PLAN_REQUIRED,
            'broadcastData.plan_id.exists' => self::PLAN_INVALID,
        ];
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
