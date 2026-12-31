<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

use App\Support\Localization\PublicLocale;
use Illuminate\Validation\Rule;

/**
 * PUT /api/locale: the UI language switch (any role).
 */
final class UpdateLocaleRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'locale' => ['required', 'string', Rule::in(PublicLocale::supported())],
        ];
    }
}
