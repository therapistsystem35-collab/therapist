<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Services;

use App\Domains\Exercises\Exceptions\ExerciseProgramTooLargeException;
use App\Domains\Exercises\Interface\Repositories\IExerciseProgramRepository;
use App\Domains\Exercises\Interface\Services\IExerciseProgramMediaService;
use App\Domains\Exercises\Interface\Services\IExerciseProgramService;
use App\Domains\Exercises\Support\ExerciseVideoLink;
use App\Domains\Sessions\Models\SessionExercise;

/**
 * Turns a session's exercise assignments into the display rows of the patient
 * PDF: dose, steps, notes, picture and video link, plus whether a card is
 * short enough to be kept on one page.
 */
class ExerciseProgramService implements IExerciseProgramService
{
    /**
     * Page body height in estimate units. DomPDF lays out at 96 dpi, so the 685 pt of usable body
     * is about 913 px, and the estimate below runs about 25 percent high; a card over this really
     * is taller than a page.
     */
    private const int PAGE_BODY_PX = 1100;

    private const int CHARS_PER_LINE = 70;

    private const int LINE_PX = 20;

    public function __construct(
        private readonly IExerciseProgramRepository $repository,
        private readonly IExerciseProgramMediaService $mediaService,
    ) {}

    public function cardsForSession(int $sessionId): array
    {
        $assignments = $this->repository->assignmentsForSession($sessionId);

        if ($assignments->count() > self::MAX_EXERCISES) {
            throw ExerciseProgramTooLargeException::overLimit($assignments->count(), self::MAX_EXERCISES);
        }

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
        $steps = $this->steps($exercise->instructions);
        $dose = array_values(array_filter([
            $assignment->sets !== null ? ['label' => 'Sets', 'value' => (string) $assignment->sets] : null,
            $assignment->reps !== null ? ['label' => 'Reps', 'value' => (string) $assignment->reps] : null,
            $this->weight($assignment->weight),
            $this->hold($assignment->duration_seconds),
        ]));
        $frequency = $assignment->frequencyParts();
        $videoUrl = ExerciseVideoLink::normalize($exercise->video_url);

        return [
            'number' => $number,
            'name' => trim((string) $exercise->name),
            'media' => $media,
            'dose' => $dose,
            'frequency' => $frequency,
            'equipment' => $equipment,
            'notes' => $notes,
            'description' => $description,
            'steps' => $steps,
            'videoUrl' => $videoUrl,
            'keepTogether' => $this->estimatedHeight($media?->height(), $dose, $frequency, $description, $steps, $equipment, $notes, $videoUrl) <= self::PAGE_BODY_PX,
        ];
    }

    /**
     * Rough printed height of a card in CSS px. A card taller than a page body
     * cannot be kept whole, so it is allowed to break.
     *
     * @param  list<array{label: string, value: string}>  $dose
     * @param  list<string>  $frequency
     * @param  list<string>  $steps
     */
    private function estimatedHeight(?int $mediaHeight, array $dose, array $frequency, ?string $description, array $steps, ?string $equipment, ?string $notes, ?string $videoUrl): int
    {
        $height = 36 + 40;

        // Top row: media on the left, dose box on the right (narrow, items stacked); the taller one sets the row.
        $doseHeight = $dose === [] && $frequency === [] ? 0 : 34 + count($dose) * 26 + count($frequency) * 2 * 20;
        $height += max($mediaHeight ?? 0, $doseHeight);

        $height += $this->lines($description) * self::LINE_PX + ($description !== null ? 8 : 0);

        if ($steps !== []) {
            $height += 28;

            foreach ($steps as $step) {
                $height += $this->lines($step) * self::LINE_PX + 4;
            }
        }

        $height += $equipment !== null ? self::LINE_PX : 0;
        $height += $notes !== null ? $this->lines($notes) * self::LINE_PX + 22 : 0;
        $height += $videoUrl !== null ? 42 : 0;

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

    private function weight(float|int|null $weight): ?array
    {
        if ($weight === null || (float) $weight <= 0.0) {
            return null;
        }

        return ['label' => 'Weight', 'value' => rtrim(rtrim(number_format((float) $weight, 2, '.', ''), '0'), '.').' kg'];
    }

    private function hold(?int $seconds): ?array
    {
        if ($seconds === null || $seconds <= 0) {
            return null;
        }

        $minutes = intdiv($seconds, 60);
        $rest = $seconds % 60;
        $value = match (true) {
            $minutes === 0 => $rest.' sec',
            $rest === 0 => $minutes.' min',
            default => $minutes.' min '.$rest.' sec',
        };

        return ['label' => 'Hold', 'value' => $value];
    }

    /**
     * One step per non-empty line. A leading "1." or bullet the therapist typed
     * is dropped, because the card numbers the steps itself.
     *
     * @return list<string>
     */
    private function steps(?string $instructions): array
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
