<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Requests;

use App\Domains\Injuries\Support\IcfItems;
use App\Domains\Injuries\Support\IcfPrefillSources;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Save an ICF chart (create or edit): its date, an optional title and notes, and every item of its six boxes. An
 * item's qualifier is for the rated boxes only and its polarity for environmental factors only (IcfItems).
 */
final class IcfChartRules
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'chart_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'title' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['present', 'array', 'max:'.IcfItems::MAX_ITEMS],
            'items.*' => ['array:id,box,text,qualifier,polarity,code,source', static function (string $attribute, mixed $value, Closure $fail): void {
                $reason = is_array($value) ? IcfItems::invalidReason($value) : null;
                if ($reason !== null) {
                    $fail($reason);
                }
            }],
            'items.*.id' => ['required', 'string', 'max:'.IcfItems::MAX_ID, 'distinct'],
            'items.*.box' => ['required', Rule::in(IcfItems::BOXES)],
            'items.*.text' => ['required', 'string', 'max:'.IcfItems::MAX_TEXT],
            'items.*.qualifier' => ['nullable', 'integer', 'between:0,4'],
            'items.*.polarity' => ['nullable', Rule::in(IcfItems::POLARITIES)],
            'items.*.code' => ['nullable', 'string', 'max:'.IcfItems::MAX_CODE],
            'items.*.source' => ['nullable', Rule::in(array_keys(IcfPrefillSources::BOX_OF))],
        ];
    }
}
