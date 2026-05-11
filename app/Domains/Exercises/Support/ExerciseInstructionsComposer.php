<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

final class ExerciseInstructionsComposer
{
    public static function compose(
        ?string $baseInstructions,
        ?string $programType,
        ?string $programDuration,
        ?string $programSets,
        ?string $programReps,
        ?string $videoUrl,
    ): ?string {
        $base = $baseInstructions !== null && $baseInstructions !== ''
            ? trim($baseInstructions)
            : '';

        $lines = [];
        if ($programType !== null && $programType !== '') {
            $lines[] = 'Type: '.$programType;
        }
        if ($programDuration !== null && $programDuration !== '') {
            $lines[] = 'Duration: '.$programDuration;
        }
        if ($programSets !== null && $programSets !== '') {
            $lines[] = 'Sets: '.$programSets;
        }
        if ($programReps !== null && $programReps !== '') {
            $lines[] = 'Reps: '.$programReps;
        }
        if ($videoUrl !== null && $videoUrl !== '') {
            $lines[] = 'Video: '.$videoUrl;
        }

        if ($lines === []) {
            return $base === '' ? null : $base;
        }

        $block = implode("\n", $lines);

        if ($base === '') {
            return $block;
        }

        return $base."\n\n——\n".$block;
    }
}
