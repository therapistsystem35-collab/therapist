<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Requests;

use App\Domains\Therapists\Support\CaseTabLayout;
use Illuminate\Validation\Rule;

/**
 * The case page's Customize layout modal: the tabs switched off (Overview cannot be).
 */
final class TherapistCaseTabsRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'hidden' => ['present', 'array', 'max:'.count(CaseTabLayout::HIDEABLE)],
            'hidden.*' => ['required', 'string', 'distinct', Rule::in(CaseTabLayout::HIDEABLE)],
        ];
    }
}
