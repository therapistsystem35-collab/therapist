<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\Actions\ListExerciseLibraryAction;
use App\Domains\Exercises\Actions\PinExerciseAction;
use App\Domains\Exercises\Actions\UnpinExerciseAction;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ListExerciseLibraryData;
use App\Domains\Exercises\DTO\PinExerciseData;
use App\Domains\Exercises\DTO\UnpinExerciseData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Exceptions\ExercisePinLimitExceededException;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;
use App\Domains\Exercises\Support\ExercisePinOrder;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\HandlesPhysioExerciseWrite;
use App\Filament\Physio\Concerns\ManagesPhysioExerciseCreateForm;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

class Exercises extends Page
{
    use HandlesPhysioExerciseWrite;
    use ManagesPhysioExerciseCreateForm;
    use NotifiesWithFilament;
    use RequiresActiveTherapistSubscription;
    use WithFileUploads;

    private const int PER_PAGE = ExerciseLibraryQueryData::DEFAULT_PER_PAGE;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    protected static ?string $navigationLabel = 'Exercises';

    protected static ?int $navigationSort = 40;

    protected static string|\UnitEnum|null $navigationGroup = 'Clinical';

    protected static ?string $slug = 'exercises';

    protected string $view = 'filament.physio.pages.exercises';

    /**
     * Keep "Exercises" highlighted on nested exercise detail SPA navigations.
     *
     * @return string|array<string>
     */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return 'filament.physio.pages.exercises*';
    }

    /**
     * First page of exercise cards (server-paginated).
     *
     * @var list<array<string, mixed>>
     */
    public array $libraryRows = [];

    /**
     * @var array{current_page: int, last_page: int, per_page: int, total: int, has_more: bool}
     */
    public array $libraryMeta = [
        'current_page' => 1,
        'last_page' => 1,
        'per_page' => self::PER_PAGE,
        'total' => 0,
        'has_more' => false,
    ];

    /**
     * @var array{
     *     total: int,
     *     defaultLibrary: int,
     *     myCustom: int,
     *     myActive: int,
     *     myInactive: int,
     * }
     */
    public array $libraryStats = [
        'total' => 0,
        'defaultLibrary' => 0,
        'myCustom' => 0,
        'myActive' => 0,
        'myInactive' => 0,
    ];

    /**
     * @var array<string, list<string>>
     */
    public array $targetMusclesByBodyArea = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('viewAny', Exercise::class);

        $therapistUserId = (int) auth()->id();
        $result = app(ListExerciseLibraryAction::class)->execute(new ListExerciseLibraryData(
            panel: ExerciseApiPanel::Physio,
            query: new ExerciseLibraryQueryData(
                page: 1,
                perPage: self::PER_PAGE,
            ),
            therapistUserId: $therapistUserId,
            includeStats: true,
        ));

        $this->libraryRows = $result['data'];
        $this->libraryMeta = $result['meta'];
        $this->libraryStats = $result['stats'] ?? [
            'total' => 0,
            'defaultLibrary' => 0,
            'myCustom' => 0,
            'myActive' => 0,
            'myInactive' => 0,
        ];
        $this->targetMusclesByBodyArea = $result['filterOptions']['target_muscles_by_body_area'] ?? [];
    }

    public function getTitle(): string
    {
        return 'Exercises';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        $this->validateCreateExerciseProperty($propertyName);
    }

    public function submitCreateExercise(): void
    {
        $exercise = $this->persistPhysioExerciseFromCreateForm();
        $uploadError = $this->uploadCreateDocumentsForExercise((int) $exercise->id);
        $exerciseRow = ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, (int) auth()->id());

        if ($uploadError !== null) {
            $this->notifyError($exercise->name.' was saved, but an attachment failed: '.$uploadError);
        } else {
            $this->notifySuccess($exercise->name.' was saved to your library.');
        }

        $this->resetCreateForm();
        $this->dispatch('exercise-created', exercise: $exerciseRow);
        $this->dispatch('close-create-exercise-modal');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    public function createExercise(array $payload): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('createExercise', 30, 60)) {
            $message = 'Too many exercise create requests. Please wait a moment and try again.';
            $this->notifyError($message);

            return ['ok' => false, 'error' => $message];
        }

        $this->authorize('create', Exercise::class);

        $payload = $this->prepareExercisePayload($payload);

        try {
            $validated = Validator::make($payload, $this->exercisePayloadRules())->validate();
        } catch (ValidationException $exception) {
            $first = $exception->validator->errors()->first() ?? 'Please check the form and try again.';
            $this->notifyError($first);

            return ['ok' => false, 'error' => $first];
        }

        $dto = ExercisePayloadNormalizer::toCreateData(
            $validated,
            userId: (int) auth()->id(),
            isDefault: false,
        );

        try {
            $exercise = app(CreateExerciseAction::class)->execute($dto);
        } catch (\Throwable $e) {
            report($e);

            $body = config('app.debug')
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            $this->notifyError($body);

            return ['ok' => false, 'error' => $body];
        }

        $this->notifySuccess($exercise->name.' was saved to your library.');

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

        if (! ExerciseRateLimiter::attemptLivewire('updateExercise', 30, 60)) {
            $message = 'Too many exercise update requests. Please wait a moment and try again.';
            $this->notifyError($message);

            return ['ok' => false, 'error' => $message];
        }

        return $this->updatePhysioExercise($id, $payload);
    }

    public function notifyClientError(string $message): void
    {
        $this->notifyError($message);
    }

    /**
     * Long text fields omitted from library card JSON — fetch on edit open.
     *
     * @return array{desc: string, instructions: string, video_url: string}
     */
    public function loadExerciseEditFields(int $id): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $exercise = app(ExerciseRepository::class)->findByIdOrFail($id);
        $this->authorize('update', $exercise);

        return [
            'desc' => (string) ($exercise->desc ?? ''),
            'instructions' => (string) ($exercise->instructions ?? ''),
            'video_url' => (string) ($exercise->video_url ?? ''),
        ];
    }

    public function togglePin(int $exerciseId): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('togglePin', 30, 60)) {
            Notification::make()
                ->title('Too many pin requests. Please wait a moment and try again.')
                ->danger()
                ->send();

            return;
        }

        $therapistUserId = (int) auth()->id();
        $exercise = app(ExerciseRepository::class)->findById($exerciseId);

        if ($exercise === null) {
            throw (new ModelNotFoundException)->setModel(Exercise::class);
        }

        $this->authorize('update', $exercise);

        $wasPinned = ExercisePinOrder::isPinned($therapistUserId, $exerciseId);

        try {
            if ($wasPinned) {
                app(UnpinExerciseAction::class)->execute(new UnpinExerciseData(
                    exerciseId: $exerciseId,
                    therapistUserId: $therapistUserId,
                ));
            } else {
                app(PinExerciseAction::class)->execute(new PinExerciseData(
                    exerciseId: $exerciseId,
                    therapistUserId: $therapistUserId,
                ));
            }
        } catch (ExercisePinLimitExceededException $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $pinnedCount = ExercisePinOrder::countForTherapist($therapistUserId);

        $this->dispatch(
            'exercise-pin-toggled',
            exerciseId: $exerciseId,
            isPinned: ! $wasPinned,
            pinnedCount: $pinnedCount,
        );
    }
}
