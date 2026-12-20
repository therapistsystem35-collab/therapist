<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Subscriptions\Requests\SubscriptionDurationRules;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Users\Support\PersonNameRules;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Validation\Rule;

final class TherapistValidationRules
{
    public const string NAME_PATTERN = PersonNameRules::PATTERN;

    public const string LICENSE_PATTERN = '/^[A-Za-z0-9\-]+$/';

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function createRules(?int $ignoreUserId = null): array
    {
        return self::fieldRules($ignoreUserId, includeCreateOnly: true);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function editRules(?int $ignoreUserId = null): array
    {
        return self::fieldRules($ignoreUserId, includeCreateOnly: false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private static function fieldRules(?int $ignoreUserId, bool $includeCreateOnly): array
    {
        $rules = [
            'first_name' => [
                'required',
                'string',
                'min:1',
                'max:100',
                'regex:'.self::NAME_PATTERN,
            ],
            'middle_name' => [
                'nullable',
                'string',
                'max:100',
                'regex:'.self::NAME_PATTERN,
            ],
            'last_name' => [
                'required',
                'string',
                'min:1',
                'max:100',
                'regex:'.self::NAME_PATTERN,
            ],
            'email' => [
                'nullable',
                'email:rfc',
                UserCredentialGuard::uniqueEmailRule($ignoreUserId),
            ],
            'phone' => [
                'required',
                'string',
                PhoneNumberRules::validationRule(),
                UserCredentialGuard::uniquePhoneRule($ignoreUserId),
            ],
            'date_of_birth' => [
                'nullable',
                'date',
                'before:today',
                'after:1900-01-01',
            ],
            'type' => [
                $includeCreateOnly ? 'nullable' : 'required',
                'string',
                Rule::in(array_map(
                    static fn (TherapistType $case): string => $case->value,
                    TherapistType::cases(),
                )),
            ],
            'license_nb' => [
                'nullable',
                'string',
                'max:50',
                'regex:'.self::LICENSE_PATTERN,
            ],
            'clinic_address' => [
                'nullable',
                'string',
                'max:255',
            ],
            'password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],
        ];

        if ($includeCreateOnly) {
            $rules['plan_id'] = [
                'required',
                'integer',
                'exists:subscription_plans,id',
            ];
            $rules['duration_months'] = [
                'required',
                SubscriptionDurationRules::rejectInvalidToken(),
            ];
            $rules['custom_discount_percent'] = [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
            ];
            $rules['include_discount'] = [
                'nullable',
                'in:0,1',
            ];
            $rules['discount_id'] = [
                'nullable',
                'integer',
                'exists:discount_subscription_plans,id',
            ];
        }

        return $rules;
    }

    /**
     * Create and edit share the messages.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'email.email' => 'Please enter a valid email address.',
            'email.unique' => 'This email is already registered.',
            'first_name.required' => 'First name is required.',
            'first_name.min' => 'First name must be at least 1 character.',
            'first_name.max' => 'First name must not exceed 100 characters.',
            'first_name.regex' => 'First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'middle_name.max' => 'Middle name must not exceed 100 characters.',
            'middle_name.regex' => 'Middle name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'last_name.required' => 'Last name is required.',
            'last_name.min' => 'Last name must be at least 1 character.',
            'last_name.max' => 'Last name must not exceed 100 characters.',
            'last_name.regex' => 'Last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            'phone.required' => 'Phone number is required.',
            'phone.regex' => PhoneNumberRules::invalidMessage(),
            'phone.unique' => 'This phone number is already registered.',
            'date_of_birth.date' => 'Please enter a valid date.',
            'date_of_birth.before' => 'Date of birth cannot be in the future.',
            'date_of_birth.after' => 'Please enter a valid date of birth.',
            'type.required' => 'Please select a therapist type.',
            'type.in' => 'Invalid therapist type selected.',
            'license_nb.regex' => 'License number may only contain letters, numbers, and hyphens.',
            'password.min' => 'Password must be at least 8 characters.',
            'password.confirmed' => 'Password confirmation does not match.',
            'plan_id.required' => 'Please select a subscription plan.',
            'plan_id.exists' => 'Selected plan is invalid.',
            'duration_months.required' => 'Please select a subscription duration.',
            'duration_months.in' => 'Invalid duration selected.',
            'custom_discount_percent.numeric' => 'Custom discount must be a number.',
            'custom_discount_percent.min' => 'Custom discount cannot be negative.',
            'custom_discount_percent.max' => 'Custom discount cannot exceed 100 percent.',
            'discount_id.exists' => 'The selected discount is invalid.',
        ];
    }
}
