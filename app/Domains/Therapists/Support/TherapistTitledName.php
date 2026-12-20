<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

/**
 * Every therapist is shown as "Dr." before their name, in reminders and on the booking pages.
 * There is no title setting: a name already typed with "Dr" is left as it is, so it never reads "Dr. Dr.".
 */
final class TherapistTitledName
{
    public const TITLE = 'Dr.';

    public static function for(string $name): string
    {
        $name = trim($name);

        if ($name === '' || preg_match('/^dr\b\.?/i', $name) === 1) {
            return $name;
        }

        return self::TITLE.' '.$name;
    }
}
