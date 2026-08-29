<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Patients\Support\PhoneNumberRules;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Users\Support\PersonNameRules;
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
        return self::fieldRules('createData', $ignoreUserId, includeCreateOnly: true);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function editRules(?int $ignoreUserId = null): array
    {
        return self::fieldRules('editData', $ignoreUserId, includeCreateOnly: false);
    }

    /**
     * @return array<string, string>
     */
    public static function createMessages(): array
    {
        return self::messagesForPrefix('createData');
    }

    /**
     * @return array<string, string>
     */
    public static function editMessages(): array
    {
        return self::messagesForPrefix('editData');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private static function fieldRules(string $prefix, ?int $ignoreUserId, bool $includeCreateOnly): array
    {
        $rules = [
            "{$prefix}.first_name" => [
                'required',
                'string',
                'min:1',
                'max:100',
                'regex:'.self::NAME_PATTERN,
            ],
            "{$prefix}.middle_name" => [
                'nullable',
                'string',
                'max:100',
                'regex:'.self::NAME_PATTERN,
            ],
            "{$prefix}.last_name" => [
                'required',
                'string',
                'min:1',
                'max:100',
                'regex:'.self::NAME_PATTERN,
            ],
            "{$prefix}.email" => [
                'required',
                'email:rfc',
                UserCredentialGuard::uniqueEmailRule($ignoreUserId),
            ],
            "{$prefix}.phone" => [
                'required',
                'string',
                PhoneNumberRules::validationRule(),
                UserCredentialGuard::uniquePhoneRule($ignoreUserId),
            ],
            "{$prefix}.date_of_birth" => [
                'required',
                'date',
                'before:today',
                'after:1900-01-01',
            ],
            "{$prefix}.type" => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (TherapistType $case): string => $case->value,
                    TherapistType::cases(),
                )),
            ],
            "{$prefix}.license_nb" => [
                'nullable',
                'string',
                'max:50',
                'regex:'.self::LICENSE_PATTERN,
            ],
            "{$prefix}.clinic_address" => [
                'nullable',
                'string',
                'max:255',
            ],
            "{$prefix}.password" => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],
        ];

        if ($includeCreateOnly) {
            $rules["{$prefix}.plan_id"] = [
                'required',
                'integer',
                'exists:subscription_plans,id',
            ];
            $rules["{$prefix}.duration_months"] = [
                'required',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $raw = is_int($value) || is_float($value)
                        ? (string) (int) $value
                        : trim((string) $value);

                    if (preg_match('/^d:([1-9]\d{0,3})$/', $raw, $matches) === 1) {
                        $days = (int) $matches[1];

                        if ($days < 1 || $days > 1000) {
                            $fail('Invalid duration selected.');
                        }

                        return;
                    }

                    if (preg_match('/^c:(\d{1,2})$/', $raw, $matches) === 1) {
                        if (! SubscriptionPlanPricing::isValidCustomMonths((int) $matches[1])) {
                            $fail('Custom duration must be between 1 and 12 months.');
                        }

                        return;
                    }

                    if (! in_array($raw, ['1', '12'], true)) {
                        $fail('Invalid duration selected.');
                    }
                },
            ];
            $rules["{$prefix}.custom_discount_percent"] = [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
            ];
            $rules["{$prefix}.include_discount"] = [
                'nullable',
                'in:0,1',
            ];
            $rules["{$prefix}.discount_id"] = [
                'nullable',
                'integer',
                'exists:discount_subscription_plans,id',
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private static function messagesForPrefix(string $prefix): array
    {
        return [
            "{$prefix}.email.required" => 'Email address is required.',
            "{$prefix}.email.email" => 'Please enter a valid email address.',
            "{$prefix}.email.unique" => 'This email is already registered.',
            "{$prefix}.first_name.required" => 'First name is required.',
            "{$prefix}.first_name.min" => 'First name must be at least 1 character.',
            "{$prefix}.first_name.max" => 'First name must not exceed 100 characters.',
            "{$prefix}.first_name.regex" => 'First name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            "{$prefix}.middle_name.max" => 'Middle name must not exceed 100 characters.',
            "{$prefix}.middle_name.regex" => 'Middle name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            "{$prefix}.last_name.required" => 'Last name is required.',
            "{$prefix}.last_name.min" => 'Last name must be at least 1 character.',
            "{$prefix}.last_name.max" => 'Last name must not exceed 100 characters.',
            "{$prefix}.last_name.regex" => 'Last name must start with a letter and may only contain letters, digits, spaces, apostrophes, hyphens, and periods.',
            "{$prefix}.phone.required" => 'Phone number is required.',
            "{$prefix}.phone.regex" => PhoneNumberRules::invalidMessage(),
            "{$prefix}.phone.unique" => 'This phone number is already registered.',
            "{$prefix}.date_of_birth.required" => 'Date of birth is required.',
            "{$prefix}.date_of_birth.date" => 'Please enter a valid date.',
            "{$prefix}.date_of_birth.before" => 'Date of birth cannot be in the future.',
            "{$prefix}.date_of_birth.after" => 'Please enter a valid date of birth.',
            "{$prefix}.type.required" => 'Please select a therapist type.',
            "{$prefix}.type.in" => 'Invalid therapist type selected.',
            "{$prefix}.license_nb.regex" => 'License number may only contain letters, numbers, and hyphens.',
            "{$prefix}.password.min" => 'Password must be at least 8 characters.',
            "{$prefix}.password.confirmed" => 'Password confirmation does not match.',
            "{$prefix}.plan_id.required" => 'Please select a subscription plan.',
            "{$prefix}.plan_id.exists" => 'Selected plan is invalid.',
            "{$prefix}.duration_months.required" => 'Please select a subscription duration.',
            "{$prefix}.duration_months.in" => 'Invalid duration selected.',
            "{$prefix}.custom_discount_percent.numeric" => 'Custom discount must be a number.',
            "{$prefix}.custom_discount_percent.min" => 'Custom discount cannot be negative.',
            "{$prefix}.custom_discount_percent.max" => 'Custom discount cannot exceed 100 percent.',
            "{$prefix}.discount_id.exists" => 'The selected discount is invalid.',
        ];
    }
}
