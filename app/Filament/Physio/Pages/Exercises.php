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
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('viewAny', Exercise::class);

        $this->libraryRows = $this->mapPhysioLibraryRows(
            $exerciseRepository->listForPhysioTherapistOrderedByName((int) auth()->id()),
        );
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
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('create', Exercise::class);

        $payload = $this->prepareExercisePayload($payload);

        try {
            $validated = Validator::make($payload, $this->exercisePayloadRules())->validate();
        } catch (ValidationException $exception) {
            $first = $exception->validator->errors()->first() ?? 'Please check the form and try again.';

            return ['ok' => false, 'error' => $first];
        }

        $dto = new CreateExerciseData(
            name: trim($validated['name']),
            desc: $this->trimmedOrNull($validated['desc'] ?? null),
            instructions: $this->trimmedOrNull($validated['instructions'] ?? null),
            targetMuscle: $this->trimmedOrNull($validated['target_munscle'] ?? null),
            bodyArea: $this->mapNotSpecifiedToNull($validated['body_area']),
            difficultyLevel: $this->mapNotSpecifiedToNull($validated['difficulety_klevel']),
            equipmentNeeded: $this->trimmedOrNull($validated['equipment_needed'] ?? null),
            userId: (int) auth()->id(),
            isActive: true,
            isDefault: false,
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
            'exercise' => ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, (int) auth()->id()),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    public function updateExercise(int $id, array $payload): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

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

        $payload = $this->prepareExercisePayload($payload);

        try {
            $validated = Validator::make($payload, $this->exercisePayloadRules())->validate();
        } catch (ValidationException $exception) {
            $first = $exception->validator->errors()->first() ?? 'Please check the form and try again.';

            return ['ok' => false, 'error' => $first];
        }

        $dto = new UpdateExerciseData(
            id: $id,
            name: trim($validated['name']),
            desc: $this->trimmedOrNull($validated['desc'] ?? null),
            instructions: $this->trimmedOrNull($validated['instructions'] ?? null),
            targetMuscle: $this->trimmedOrNull($validated['target_munscle'] ?? null),
            bodyArea: $this->mapNotSpecifiedToNull($validated['body_area']),
            difficultyLevel: $this->mapNotSpecifiedToNull($validated['difficulety_klevel']),
            equipmentNeeded: $this->trimmedOrNull($validated['equipment_needed'] ?? null),
            userId: $exercise->user_id !== null ? (int) $exercise->user_id : null,
            isActive: (bool) $exercise->is_active,
            isDefault: (bool) $exercise->is_default,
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
            'exercise' => ExerciseLibraryRowPresenter::toPhysioLibraryArray($updated, (int) auth()->id()),
        ];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, Exercise>  $exercises
     * @return list<array<string, mixed>>
     */
    private function mapPhysioLibraryRows($exercises): array
    {
        $therapistUserId = (int) auth()->id();

        return $exercises
            ->map(static fn (Exercise $exercise): array => ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, $therapistUserId))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function exercisePayloadRules(): array
    {
        $bodyIn = 'Shoulder,Core,Knee,Hip,Back,Ankle,Not specified';
        $difficultyIn = 'Beginner,Intermediate,Advanced,Not specified';

        return [
            'name' => ['required', 'string', 'min:1', 'max:255'],
            'desc' => ['nullable', 'string', 'max:5000'],
            'instructions' => ['nullable', 'string', 'max:65000'],
            'target_munscle' => ['nullable', 'string', 'max:255'],
            'body_area' => ['required', 'string', 'in:'.$bodyIn],
            'difficulety_klevel' => ['required', 'string', 'in:'.$difficultyIn],
            'equipment_needed' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function prepareExercisePayload(array $payload): array
    {
        foreach (['name', 'desc'] as $key) {
            if (isset($payload[$key]) && is_string($payload[$key])) {
                $payload[$key] = trim($payload[$key]);
            }
        }

        foreach (['desc', 'instructions', 'target_munscle', 'equipment_needed'] as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }
            if (is_string($payload[$key]) && trim($payload[$key]) === '') {
                $payload[$key] = null;
            }
        }

        return $payload;
    }

    private function mapNotSpecifiedToNull(string $value): ?string
    {
        return $value === 'Not specified' ? null : $value;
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
