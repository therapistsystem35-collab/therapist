<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Requests;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactResolver;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadEmail;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadInstagramHandle;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadWebsite;
use App\Domains\Users\Support\AdminUserFieldGuard;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Validation rules for the admin lead form (create and edit share it). The field rules match what
 * the import accepts, so a lead that can be imported can also be typed in. `$prefix` namespaces the
 * keys when the form is nested; the API sends it flat.
 */
final class TherapistLeadRules
{
    /**
     * The flat form the admin API validates.
     *
     * @return array<string, mixed>
     */
    public static function form(): array
    {
        return self::forForm('');
    }

    /**
     * @return array<string, string>
     */
    public static function formMessages(): array
    {
        return self::messages('');
    }

    /**
     * @return array<string, mixed>
     */
    public static function forForm(string $prefix): array
    {
        $p = $prefix === '' ? '' : $prefix.'.';

        return [
            $p.'name' => ['required', 'string', 'min:1', 'max:255'],
            $p.'phone' => ['nullable', 'string', 'required_without_all:'.$p.'instagram_handle,'.$p.'email', 'regex:'.AdminUserFieldGuard::E164_PATTERN],
            $p.'instagram_handle' => ['nullable', 'string', 'max:200', self::instagramRule()],
            $p.'email' => ['nullable', 'string', 'max:'.TherapistLeadEmail::MAX_LENGTH, self::emailRule()],
            $p.'status' => ['required', 'string', Rule::in(TherapistLeadStatus::values())],
            $p.'source' => ['nullable', 'string', Rule::in(TherapistLeadSource::values())],
            $p.'type' => ['nullable', 'string', Rule::in(TherapistLeadType::values())],
            $p.'city' => ['nullable', 'string', 'max:120'],
            $p.'region' => ['nullable', 'string', 'max:120'],
            $p.'website' => ['nullable', 'string', 'max:'.TherapistLeadWebsite::MAX_LENGTH, self::websiteRule()],
            $p.'followers' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            $p.'found_at' => ['nullable', 'date_format:Y-m-d'],
            $p.'follow_up_date' => ['nullable', 'date'],
            $p.'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $prefix = ''): array
    {
        $p = $prefix === '' ? '' : $prefix.'.';

        return [
            $p.'name.required' => 'Name is required.',
            $p.'phone.required_without_all' => TherapistLeadContactResolver::MESSAGE_CONTACT_REQUIRED,
            $p.'phone.regex' => TherapistLeadContactResolver::MESSAGE_PHONE_INVALID,
            $p.'email.max' => TherapistLeadContactResolver::MESSAGE_EMAIL_INVALID,
            $p.'status.required' => 'Status is required.',
            $p.'status.in' => 'Please select a valid status.',
            $p.'source.in' => 'Please select a valid source.',
            $p.'type.in' => 'Please select a valid type.',
            $p.'followers.integer' => 'Followers must be a whole number.',
            $p.'followers.min' => 'Followers cannot be negative.',
            $p.'found_at.date_format' => 'Found date must be a valid date.',
        ];
    }

    private static function instagramRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && trim($value) !== '' && TherapistLeadInstagramHandle::normalize($value) === null) {
                $fail(TherapistLeadContactResolver::MESSAGE_INSTAGRAM_INVALID);
            }
        };
    }

    /**
     * The same check the action applies (FILTER_VALIDATE_EMAIL after trim and lowercase), so the
     * form never accepts an address the action would refuse.
     */
    private static function emailRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && trim($value) !== '' && TherapistLeadEmail::normalize($value) === null) {
                $fail(TherapistLeadContactResolver::MESSAGE_EMAIL_INVALID);
            }
        };
    }

    private static function websiteRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && trim($value) !== '' && TherapistLeadWebsite::normalize($value) === null) {
                $fail(TherapistLeadContactResolver::MESSAGE_WEBSITE_INVALID);
            }
        };
    }
}
