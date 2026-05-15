<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Filament\Physio\Concerns\HandlesPhysioExerciseWrite;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Exercises extends Page
{
    use HandlesPhysioExerciseWrite;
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

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getBodyAreaOptions(): array
    {
        return ExerciseBodyAreas::options();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getTargetMuscleOptions(): array
    {
        return ExerciseTargetMuscles::options();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function getDifficultyLevelOptions(): array
    {
        return ExerciseDifficultyLevels::options();
    }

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
            targetMuscle: $this->mapNotSpecifiedToNull($validated['target_munscle']),
            bodyArea: $this->mapNotSpecifiedToNull($validated['body_area']),
            difficultyLevel: $this->mapNotSpecifiedToNull($validated['difficulety_klevel']),
            equipmentNeeded: $this->trimmedOrNull($validated['equipment_needed'] ?? null),
            userId: (int) auth()->id(),
            isActive: (bool) $validated['is_active'],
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
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        return $this->updatePhysioExercise($id, $payload);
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

}
