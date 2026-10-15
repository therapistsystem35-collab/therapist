<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

/**
 * Splits an exercise's instructions into numbered steps, shared by the
 * program PDF and the public play page.
 */
final class ExerciseInstructionSteps
{
    /**
     * One step per non-empty line. A leading "1." or bullet the therapist typed
     * is dropped, because the card numbers the steps itself.
     *
     * @return list<string>
     */
    public static function split(?string $instructions): array
    {
        $steps = [];

        foreach (preg_split('/\R/u', (string) $instructions) ?: [] as $line) {
            $step = trim((string) preg_replace('/^\s*(?:\d+[.)]|[-*\x{2022}])\s+/u', '', $line));

            if ($step !== '') {
                $steps[] = $step;
            }
        }

        return $steps;
    }
}
