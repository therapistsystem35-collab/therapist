<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Requests;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\Users\Support\AdminUserFieldGuard;
use Illuminate\Validation\Rule;

/**
 * The admin lead form (create and edit share it).
 */
final class TherapistLeadRules
{
    /**
     * @return array<string, mixed>
     */
    public static function form(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:255'],
            'phone' => ['required', 'string', 'regex:'.AdminUserFieldGuard::E164_PATTERN],
            'status' => ['required', 'string', Rule::in(TherapistLeadStatus::values())],
            'source' => ['nullable', 'string', Rule::in(TherapistLeadSource::values())],
            'follow_up_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Name is required.',
            'phone.required' => 'Phone number is required.',
            'phone.regex' => 'Phone number must be in E.164 format.',
            'status.required' => 'Status is required.',
            'status.in' => 'Please select a valid status.',
            'source.in' => 'Please select a valid source.',
        ];
    }
}
