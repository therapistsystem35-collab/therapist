<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Exercises extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    protected static ?string $navigationLabel = 'Exercises';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'exercises';

    protected string $view = 'filament.physio.pages.exercises';

    /**
     * Card rows for the exercises grid (server-rendered into the page for instant first paint).
     *
     * @var list<array<string, mixed>>
     */
    public array $libraryRows = [];

    public function mount(IExerciseRepository $exerciseRepository): void
    {
        $this->authorize('viewAny', Exercise::class);

        $this->libraryRows = $exerciseRepository
            ->allOrderedByName()
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toArray($exercise))
            ->values()
            ->all();
    }

    public function getTitle(): string
    {
        return 'Exercises';
    }

    public function getSubheading(): ?string
    {
        return 'Manage your exercise library and assign to patients';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    public function createExercise(array $payload): array
    {
        $this->authorize('create', Exercise::class);

        $payload = $this->normalizePayloadStrings($payload);

        try {
            $validated = Validator::make($payload, [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['required', 'string', 'max:10000'],
                'bodyPart' => ['required', 'string', 'in:Shoulder,Core,Knee,Hip,Back,Ankle'],
                'difficulty' => ['required', 'string', 'in:Beginner,Intermediate,Advanced'],
                'type' => ['required', 'string', 'in:Mobility,Strength,Rehab,Balance'],
                'duration' => ['nullable', 'string', 'max:255'],
                'reps' => ['nullable', 'string', 'max:255'],
                'sets' => ['nullable', 'string', 'max:255'],
                'instructions' => ['nullable', 'string', 'max:20000'],
                'videoUrl' => ['nullable', 'string', 'url', 'max:2048'],
                'targetMuscle' => ['nullable', 'string', 'max:255'],
                'equipmentNeeded' => ['nullable', 'string', 'max:255'],
            ])->validate();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not create exercise')
                ->body($exception->validator->errors()->first() ?? 'Please check the form and try again.')
                ->danger()
                ->send();

            $first = $exception->validator->errors()->first() ?? 'Please check the form and try again.';

            return ['ok' => false, 'error' => $first];
        }

        $instructions = $this->trimmedOrNull($validated['instructions'] ?? null);

        $dto = new CreateExerciseData(
            name: trim($validated['name']),
            desc: trim($validated['description']),
            instructions: $instructions,
            targetMuscle: $this->trimmedOrNull($validated['targetMuscle'] ?? null),
            bodyArea: $validated['bodyPart'],
            difficultyLevel: $validated['difficulty'],
            equipmentNeeded: $this->trimmedOrNull($validated['equipmentNeeded'] ?? null),
            programType: $validated['type'],
            programDuration: $this->trimmedOrNull($validated['duration'] ?? null),
            programSets: $this->trimmedOrNull($validated['sets'] ?? null),
            programReps: $this->trimmedOrNull($validated['reps'] ?? null),
            videoUrl: $this->trimmedOrNull($validated['videoUrl'] ?? null),
        );

        try {
            $exercise = app(CreateExerciseAction::class)->execute($dto);
        } catch (\Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            Notification::make()
                ->title('Could not create exercise')
                ->body($body)
                ->danger()
                ->send();

            return ['ok' => false, 'error' => $body];
        }

        Notification::make()
            ->title('Exercise created')
            ->body($exercise->name.' was saved to your library.')
            ->success()
            ->send();

        return [
            'ok' => true,
            'exercise' => ExerciseLibraryRowPresenter::toArray($exercise),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    public function updateExercise(int $id, array $payload): array
    {
        $exercise = Exercise::query()->find($id);

        if ($exercise === null) {
            Notification::make()
                ->title('Exercise not found')
                ->body('This exercise may have been deleted. Refresh the page.')
                ->danger()
                ->send();

            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        $this->authorize('update', $exercise);

        $payload = $this->normalizePayloadStrings($payload);

        try {
            $validated = Validator::make($payload, [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['required', 'string', 'max:10000'],
                'bodyPart' => ['required', 'string', 'in:Shoulder,Core,Knee,Hip,Back,Ankle'],
                'difficulty' => ['required', 'string', 'in:Beginner,Intermediate,Advanced'],
                'type' => ['required', 'string', 'in:Mobility,Strength,Rehab,Balance'],
                'duration' => ['nullable', 'string', 'max:255'],
                'reps' => ['nullable', 'string', 'max:255'],
                'sets' => ['nullable', 'string', 'max:255'],
                'instructions' => ['nullable', 'string', 'max:20000'],
                'videoUrl' => ['nullable', 'string', 'url', 'max:2048'],
                'targetMuscle' => ['nullable', 'string', 'max:255'],
                'equipmentNeeded' => ['nullable', 'string', 'max:255'],
            ])->validate();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not update exercise')
                ->body($exception->validator->errors()->first() ?? 'Please check the form and try again.')
                ->danger()
                ->send();

            $first = $exception->validator->errors()->first() ?? 'Please check the form and try again.';

            return ['ok' => false, 'error' => $first];
        }

        $instructions = $this->trimmedOrNull($validated['instructions'] ?? null);

        $dto = new UpdateExerciseData(
            id: $id,
            name: trim($validated['name']),
            desc: trim($validated['description']),
            instructions: $instructions,
            targetMuscle: $this->trimmedOrNull($validated['targetMuscle'] ?? null),
            bodyArea: $validated['bodyPart'],
            difficultyLevel: $validated['difficulty'],
            equipmentNeeded: $this->trimmedOrNull($validated['equipmentNeeded'] ?? null),
            programType: $validated['type'],
            programDuration: $this->trimmedOrNull($validated['duration'] ?? null),
            programSets: $this->trimmedOrNull($validated['sets'] ?? null),
            programReps: $this->trimmedOrNull($validated['reps'] ?? null),
            videoUrl: $this->trimmedOrNull($validated['videoUrl'] ?? null),
        );

        try {
            $updated = app(UpdateExerciseAction::class)->execute($dto);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Exercise not found')
                ->body('This exercise may have been deleted. Refresh the page.')
                ->danger()
                ->send();

            return ['ok' => false, 'error' => 'Exercise not found.'];
        } catch (\Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            Notification::make()
                ->title('Could not update exercise')
                ->body($body)
                ->danger()
                ->send();

            return ['ok' => false, 'error' => $body];
        }

        Notification::make()
            ->title('Exercise updated')
            ->body($updated->name.' was saved.')
            ->success()
            ->send();

        return [
            'ok' => true,
            'exercise' => ExerciseLibraryRowPresenter::toArray($updated),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizePayloadStrings(array $payload): array
    {
        foreach (['videoUrl', 'instructions', 'duration', 'reps', 'sets', 'targetMuscle', 'equipmentNeeded'] as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }
            if (is_string($payload[$key]) && trim($payload[$key]) === '') {
                $payload[$key] = null;
            }
        }

        return $payload;
    }

    private function trimmedOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
