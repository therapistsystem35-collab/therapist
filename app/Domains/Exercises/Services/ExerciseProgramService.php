<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Services;

use App\Domains\Exercises\Enums\ExerciseProgramScope;
use App\Domains\Exercises\Exceptions\ExerciseProgramTooLargeException;
use App\Domains\Exercises\Repositories\ExerciseProgramRepository;
use App\Domains\Exercises\Support\ExerciseInstructionSteps;
use App\Domains\Exercises\Support\ExerciseVideoLink;
use App\Domains\Sessions\Models\SessionExercise;

/**
 * Turns a session's exercise assignments into the display rows of the patient
 * PDF: dose sentences, steps, notes, picture, play and video links, plus
 * whether a card is short enough to be kept on one page.
 */
class ExerciseProgramService
{
    public const int MAX_EXERCISES = 60;

    /**
     * Page body height in estimate units. Chromium lays out A4 at 96 CSS px per inch, so the usable
     * body is about 900 px, and the estimate below runs about 25 percent high; a card over this really
     * is taller than a page.
     */
    private const int PAGE_BODY_PX = 1100;

    private const int CHARS_PER_LINE = 70;

    private const int LINE_PX = 20;

    /** 10 pt between the sections inside a card. */
    private const int SECTION_GAP_PX = 13;

    public function __construct(
        private readonly ExerciseProgramRepository $repository,
        private readonly ExerciseProgramMediaService $mediaService,
        private readonly ExerciseShareService $shareService,
    ) {}

    /**
     * One display row per exercise assigned to the session, ready for the PDF view.
     * Every row printed gets its public share token here if it has none yet.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ExerciseProgramTooLargeException
     */
    public function cardsForSession(int $sessionId, ExerciseProgramScope $scope = ExerciseProgramScope::All): array
    {
        $assignments = $this->repository->assignmentsForSession($sessionId, $scope);

        if ($assignments->count() > self::MAX_EXERCISES) {
            throw ExerciseProgramTooLargeException::overLimit($assignments->count(), self::MAX_EXERCISES);
        }

        $this->shareService->ensureTokens($assignments);

        return $assignments
            ->values()
            ->map(fn (SessionExercise $assignment, int $index): array => $this->card($assignment, $index + 1))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function card(SessionExercise $assignment, int $number): array
    {
        $exercise = $assignment->exercise;
        $media = $this->mediaService->mediaFor($exercise);
        $description = $this->textOrNull($exercise->desc);
        $notes = $this->textOrNull($assignment->notes);
        $equipment = $this->humanize($exercise->equipment_needed);
        $steps = ExerciseInstructionSteps::split($exercise->instructions);
        $doseLines = $this->doseLines($assignment);
        $videoUrl = ExerciseVideoLink::normalize($exercise->video_url);
        $token = $assignment->share_token;
        $playUrl = $media !== null && is_string($token) && $token !== ''
            ? route('exercise-share.show', ['token' => $token])
            : null;

        return [
            'number' => $number,
            'name' => trim((string) $exercise->name),
            'media' => $media,
            'doseLines' => $doseLines,
            'equipment' => $equipment,
            'notes' => $notes,
            'description' => $description,
            'steps' => $steps,
            'videoUrl' => $videoUrl,
            'playUrl' => $playUrl,
            'isEmpty' => $media === null && $doseLines === [] && $steps === [] && $notes === null && $description === null,
            'keepTogether' => $this->estimatedHeight($media?->height(), $doseLines, $description, $steps, $equipment, $notes, $videoUrl !== null || $playUrl !== null) <= self::PAGE_BODY_PX,
        ];
    }

    /**
     * The dose as at most two plain sentences, only the parts that are set:
     * "3 sets of 12 reps · hold 1 min · 5 kg" and "2 times a day, 5 days a week · both sides".
     *
     * @return list<string>
     */
    private function doseLines(SessionExercise $assignment): array
    {
        $sets = $assignment->sets;
        $reps = $assignment->reps;
        $volume = match (true) {
            $sets !== null && $reps !== null => $this->count($sets, 'set').' of '.$this->count($reps, 'rep'),
            $sets !== null => $this->count($sets, 'set'),
            $reps !== null => $this->count($reps, 'rep'),
            default => null,
        };

        $amount = array_values(array_filter([$volume, $this->hold($assignment->duration_seconds), $this->weight($assignment->weight)]));
        $schedule = $assignment->frequencyParts();

        foreach ($schedule as $index => $part) {
            if ($index > 0) {
                $schedule[$index] = mb_strtolower(mb_substr($part, 0, 1)).mb_substr($part, 1);
            }
        }

        return array_values(array_filter(array_map(
            static fn (array $parts): ?string => $parts === [] ? null : ucfirst(implode(' · ', $parts)),
            [$amount, $schedule],
        )));
    }

    private function count(int $value, string $noun): string
    {
        return $value.' '.$noun.($value === 1 ? '' : 's');
    }

    /**
     * Rough printed height of a card in CSS px. A card taller than a page body
     * cannot be kept whole, so it is allowed to break.
     *
     * @param  list<string>  $doseLines
     * @param  list<string>  $steps
     */
    private function estimatedHeight(?int $mediaHeight, array $doseLines, ?string $description, array $steps, ?string $equipment, ?string $notes, bool $hasButtons): int
    {
        // Card border and padding.
        $height = 30;

        // Top row: media on the left, name and dose sentences on the right; the taller one sets the row.
        $height += max($mediaHeight ?? 0, 26 + count($doseLines) * self::LINE_PX);

        $height += $description !== null ? $this->lines($description) * self::LINE_PX + self::SECTION_GAP_PX : 0;

        if ($steps !== []) {
            $height += self::SECTION_GAP_PX + 18;

            foreach ($steps as $step) {
                $height += $this->lines($step) * self::LINE_PX + 6;
            }
        }

        $height += $equipment !== null ? self::SECTION_GAP_PX + 16 : 0;
        $height += $notes !== null ? self::SECTION_GAP_PX + 18 + $this->lines($notes) * self::LINE_PX : 0;
        $height += $hasButtons ? self::SECTION_GAP_PX + 26 : 0;

        return $height;
    }

    private function lines(?string $text): int
    {
        $lines = 0;

        foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
            $lines += max(1, (int) ceil(mb_strlen($line) / self::CHARS_PER_LINE));
        }

        return $text === null ? 0 : $lines;
    }

    private function weight(float|int|null $weight): ?string
    {
        if ($weight === null || (float) $weight <= 0.0) {
            return null;
        }

        return rtrim(rtrim(number_format((float) $weight, 2, '.', ''), '0'), '.').' kg';
    }

    private function hold(?int $seconds): ?string
    {
        if ($seconds === null || $seconds <= 0) {
            return null;
        }

        $minutes = intdiv($seconds, 60);
        $rest = $seconds % 60;

        return 'hold '.match (true) {
            $minutes === 0 => $rest.' sec',
            $rest === 0 => $minutes.' min',
            default => $minutes.' min '.$rest.' sec',
        };
    }

    private function humanize(?string $value): ?string
    {
        $text = $this->textOrNull($value === null ? null : str_replace('_', ' ', $value));

        return $text === null ? null : mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    private function textOrNull(?string $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
