<?php

declare(strict_types=1);

namespace App\Domains\Automation\Requests;

use App\Core\Support\EncryptedId;
use App\Core\Support\PeriodPresetRange;
use App\Domains\Automation\DTO\WhatsAppMessageFilterData;
use Illuminate\Validation\Rule;

/**
 * The admin WhatsApp Messages list: search, status, therapist (an EncryptedId), type, error reason, source,
 * the period (a preset, or `custom` with both dates) and the page size. An unknown status, type, source or
 * period is refused (422) with the field's own name.
 */
final class WhatsAppMessageListRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', Rule::in(WhatsAppMessageFilterData::STATUSES)],
            'therapist' => ['sometimes', 'nullable', 'string', 'max:2048', static function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value !== '' && (! is_string($value) || EncryptedId::tryDecode($value) === null)) {
                    $fail(__('validation.exists', ['attribute' => $attribute]));
                }
            }],
            'type' => ['sometimes', 'nullable', Rule::in([...array_keys(WhatsAppMessageFilterData::TYPES), 'other'])],
            'reason' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z0-9_]{1,40}$/'],
            'source' => ['sometimes', 'nullable', Rule::in(WhatsAppMessageFilterData::SOURCES)],
            'period' => ['sometimes', 'nullable', Rule::in([...array_keys(PeriodPresetRange::PRESETS), PeriodPresetRange::CUSTOM])],
            'from' => ['required_if:period,'.PeriodPresetRange::CUSTOM, 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_if:period,'.PeriodPresetRange::CUSTOM, 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'nullable', 'integer', Rule::in(self::perPageOptions())],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return list<int>
     */
    public static function perPageOptions(): array
    {
        return array_values(array_map('intval', (array) config('whatsapp_reminder_log.per_page_options', [50, 100, 200])));
    }

    public static function defaultPerPage(): int
    {
        return (int) config('whatsapp_reminder_log.default_per_page', 50);
    }
}
