<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Presenters;

use App\Domains\Exercises\Models\Exercise;

/**
 * Maps an Exercise model to the shape consumed by the physio exercises UI.
 */
final class ExerciseLibraryRowPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(Exercise $exercise): array
    {
        $parsed = self::parseStoredProgramBlock((string) ($exercise->instructions ?? ''));

        return [
            'id' => $exercise->getKey(),
            'name' => $exercise->name,
            'description' => (string) ($exercise->desc ?? ''),
            'bodyPart' => (string) ($exercise->body_area ?? ''),
            'difficulty' => (string) ($exercise->difficulety_klevel ?? ''),
            'type' => $parsed['type'],
            'duration' => $parsed['duration'],
            'reps' => $parsed['reps'],
            'sets' => $parsed['sets'],
            'instructions' => $parsed['userInstructions'],
            'videoUrl' => $parsed['videoUrl'],
            'targetMuscle' => (string) ($exercise->target_munscle ?? ''),
            'equipmentNeeded' => (string) ($exercise->equipment_needed ?? ''),
        ];
    }

    /**
     * @return array{
     *     type: string,
     *     duration: string,
     *     reps: string,
     *     sets: string,
     *     videoUrl: string,
     *     userInstructions: string
     * }
     */
    private static function parseStoredProgramBlock(string $instructions): array
    {
        $defaults = [
            'type' => '',
            'duration' => '',
            'reps' => '',
            'sets' => '',
            'videoUrl' => '',
            'userInstructions' => $instructions,
        ];

        if (! str_contains($instructions, "\n——\n")) {
            return $defaults;
        }

        [$user, $block] = explode("\n——\n", $instructions, 2);
        $parsed = $defaults;
        $parsed['userInstructions'] = $user;

        foreach (preg_split("/\r\n|\n|\r/", $block) as $line) {
            $line = trim($line);
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }

            $parts = explode(':', $line, 2);
            $key = strtolower(trim($parts[0]));
            $value = trim($parts[1] ?? '');

            match ($key) {
                'type' => $parsed['type'] = $value,
                'duration' => $parsed['duration'] = $value,
                'sets' => $parsed['sets'] = $value,
                'reps' => $parsed['reps'] = $value,
                'video' => $parsed['videoUrl'] = $value,
                default => null,
            };
        }

        return $parsed;
    }
}
