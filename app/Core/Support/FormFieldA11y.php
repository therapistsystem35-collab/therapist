<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Contracts\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * Stable ids + ARIA attrs for Pattern A form fields (forms Phase 7).
 */
final class FormFieldA11y
{
    public static function errorId(string $wireKey): string
    {
        return str_replace(['.', '_'], '-', $wireKey).'-error';
    }

    /**
     * HTML attributes for the control that owns `$wireKey` validation errors.
     *
     * @return array{aria-invalid: string, aria-describedby?: string}
     */
    public static function inputAttributes(string $wireKey, ViewErrorBag|MessageBag|null $errors = null): array
    {
        $bag = $errors;
        if ($bag === null && function_exists('session')) {
            $sessionErrors = session('errors');
            $bag = $sessionErrors instanceof MessageBag || $sessionErrors instanceof ViewErrorBag
                ? $sessionErrors
                : null;
        }

        $hasError = false;
        if ($bag instanceof ViewErrorBag || $bag instanceof MessageBag) {
            $hasError = $bag->has($wireKey);
        }

        $attrs = [
            'aria-invalid' => $hasError ? 'true' : 'false',
        ];

        if ($hasError) {
            $attrs['aria-describedby'] = self::errorId($wireKey);
        }

        return $attrs;
    }

    /**
     * Render attributes for inline use on inputs/selects/textareas.
     */
    public static function toHtml(string $wireKey, ViewErrorBag|MessageBag|null $errors = null): string
    {
        $parts = [];

        foreach (self::inputAttributes($wireKey, $errors) as $name => $value) {
            $parts[] = $name.'="'.e($value).'"';
        }

        return implode(' ', $parts);
    }
}
