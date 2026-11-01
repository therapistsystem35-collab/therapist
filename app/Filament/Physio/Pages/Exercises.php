<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Exercises\Actions\DeleteExerciseDocumentFileAction;
use App\Domains\Exercises\Actions\ListExerciseLibraryAction;
use App\Domains\Exercises\Actions\PinExerciseAction;
use App\Domains\Exercises\Actions\SetExerciseVisibilityAction;
use App\Domains\Exercises\Actions\SetExerciseVisibilityForFilterAction;
use App\Domains\Exercises\Actions\SetExerciseVisibilityForManyAction;
use App\Domains\Exercises\Actions\UnpinExerciseAction;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\DTO\ExerciseVisibilityChangeData;
use App\Domains\Exercises\DTO\ListExerciseLibraryData;
use App\Domains\Exercises\DTO\PinExerciseData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForFilterData;
use App\Domains\Exercises\DTO\SetExerciseVisibilityForManyData;
use App\Domains\Exercises\DTO\UnpinExerciseData;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Domains\Exercises\Exceptions\ExercisePinLimitExceededException;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use App\Domains\Exercises\Support\ExerciseDocumentCap;
use App\Domains\Exercises\Support\ExercisePinOrder;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Filament\Concerns\MapsExerciseDocumentRows;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\HandlesPhysioExerciseWrite;
use App\Filament\Physio\Concerns\ManagesPhysioExerciseCreateForm;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Exercises extends Page
{
    use HandlesPhysioExerciseWrite;
    use ManagesPhysioExerciseCreateForm;
    use MapsExerciseDocumentRows;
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
     *     active: int,
     *     defaultLibrary: int,
     *     defaultActive: int,
     *     myCustom: int,
     *     myActive: int,
     *     myInactive: int,
     * }
     */
    public array $libraryStats = [
        'total' => 0,
        'active' => 0,
        'defaultLibrary' => 0,
        'defaultActive' => 0,
        'myCustom' => 0,
        'myActive' => 0,
        'myInactive' => 0,
    ];

    /**
     * @var array<string, list<string>>
     */
    public array $targetMusclesByBodyArea = [];

    /**
     * Library edit modal state; the same shape as the details page's $editData.
     *
     * @var array<string, mixed>
     */
    public array $editData = [
        'name' => '',
        'desc' => '',
        'instructions' => '',
        'video_url' => '',
        'target_munscle' => 'Not specified',
        'body_area' => 'Not specified',
        'difficulety_klevel' => 'Not specified',
        'equipment_needed' => '',
        'is_active' => true,
    ];

    #[Locked]
    public ?int $editingExerciseId = null;

    /**
     * Stored select values of the exercise being edited that are not in the catalog
     * (legacy or imported). Shown as an extra option so a save keeps them.
     *
     * @var array<string, string>
     */
    public array $editLegacy = [];

    /**
     * Attachments of the exercise being edited (id, file name, size, url, category).
     *
     * @var list<array<string, mixed>>
     */
    public array $editExistingDocuments = [];

    /**
     * New files chosen in the edit modal; uploaded when the form is saved.
     *
     * @var list<TemporaryUploadedFile>|array<int, mixed>
     */
    public array $editDocuments = [];

    public function mount(): void
    {
        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('physio-dashboard/exercises')
        ) {
            $this->redirect('/next/physio-dashboard/exercises', navigate: false);

            return;
        }

        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->authorize('viewAny', Exercise::class);

        $therapistUserId = (int) auth()->id();
        $result = app(ListExerciseLibraryAction::class)->execute(new ListExerciseLibraryData(
            panel: ExerciseApiPanel::Physio,
            query: new ExerciseLibraryQueryData(
                page: 1,
                perPage: self::PER_PAGE,
                activeStatus: ExerciseLibraryQueryData::PHYSIO_DEFAULT_ACTIVE_STATUS,
            ),
            therapistUserId: $therapistUserId,
            includeStats: true,
        ));

        $this->libraryRows = $result['data'];
        $this->libraryMeta = $result['meta'];
        $this->libraryStats = $result['stats'] ?? $this->libraryStats;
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

        if ($exercise === null) {
            return;
        }

        $uploadError = $this->uploadDocumentsForExercise((int) $exercise->id, $this->createDocuments);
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
     * Loads one of the therapist's own exercises into $editData for the edit modal.
     * The library card rows omit the long fields, so everything is read from the record here.
     */
    public function openEditExercise(int $id): bool
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $exercise = app(ExerciseRepository::class)->findByIdOrFail($id);
        $this->authorize('update', $exercise);

        $this->resetValidation();
        $this->editingExerciseId = (int) $exercise->getKey();
        $this->editData = [
            ...$this->clinicalFieldsFromLibraryRow(ExerciseLibraryRowPresenter::toArray($exercise)),
            'is_active' => (bool) $exercise->is_active,
        ];
        $this->editLegacy = ExerciseFormRules::offCatalogChoices($exercise->only(ExerciseFormRules::CHOICE_COLUMNS));
        $this->editDocuments = [];
        $this->refreshEditDocuments();
        $this->dispatch('attachments-reset');

        return true;
    }

    /**
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    public function saveEditExercise(): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if ($this->editingExerciseId === null) {
            return ['ok' => false, 'error' => 'No exercise is being edited.'];
        }

        if (! ExerciseRateLimiter::attemptLivewire('updateExercise', 30, 60)) {
            $message = 'Too many exercise update requests. Please wait a moment and try again.';
            $this->notifyError($message);

            return ['ok' => false, 'error' => $message];
        }

        // Reject bad or too many new files before anything is written.
        $this->validate($this->editExerciseDocumentRules(), $this->editExerciseDocumentMessages());

        $exerciseId = $this->editingExerciseId;
        $result = $this->updatePhysioExercise($exerciseId, $this->editData);

        if (! ($result['ok'] ?? false)) {
            return $result;
        }

        $uploadError = $this->uploadDocumentsForExercise($exerciseId, $this->editDocuments);
        if ($uploadError !== null) {
            $this->notifyError('The exercise was saved, but an attachment failed: '.$uploadError);
        }

        $this->editingExerciseId = null;
        $this->editLegacy = [];
        $this->editDocuments = [];
        $this->editExistingDocuments = [];
        $this->dispatch('attachments-reset');

        return $result;
    }

    /**
     * Removes one attachment of the exercise being edited, right away (as on the details page).
     */
    public function removeEditDocument(int $documentId): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if ($this->editingExerciseId === null) {
            return;
        }

        if (! ExerciseRateLimiter::attemptLivewire('deleteExerciseDocument', 30, 60)) {
            $this->notifyError('Too many delete requests. Please wait a moment and try again.');

            return;
        }

        $exercise = app(ExerciseRepository::class)->findByIdOrFail($this->editingExerciseId);
        $this->authorize('update', $exercise);

        $document = app(ExerciseDocumentService::class)->findById($documentId);
        abort_unless($document !== null && (int) $document->exercise_id === (int) $exercise->getKey(), 404);

        app(DeleteExerciseDocumentFileAction::class)->execute(new DeleteExerciseDocumentData(
            documentId: $documentId,
            deletedBy: (int) auth()->id(),
        ));

        $this->refreshEditDocuments();
        $this->notifySuccess('Attachment deleted.');
        $this->dispatch('exercise-attachments-changed');
    }

    private function refreshEditDocuments(): void
    {
        $this->editExistingDocuments = $this->editingExerciseId === null
            ? []
            : $this->mapExerciseDocuments(app(ExerciseDocumentService::class)->listForExercise($this->editingExerciseId));
    }

    /**
     * @return array<string, mixed>
     */
    private function editExerciseDocumentRules(): array
    {
        $remaining = max(0, ExerciseDocumentCap::MAX_FILES_PER_EXERCISE - count($this->editExistingDocuments));

        return [
            'editDocuments' => ['nullable', 'array', 'max:'.$remaining],
            'editDocuments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function editExerciseDocumentMessages(): array
    {
        return [
            'editDocuments.max' => 'An exercise can have at most '.ExerciseDocumentCap::MAX_FILES_PER_EXERCISE.' attachments; remove one first or choose fewer files.',
            'editDocuments.*.file' => 'Each attachment must be a valid file.',
            'editDocuments.*.mimes' => 'Only PDF, JPEG, PNG, and WebP files are allowed.',
            'editDocuments.*.max' => 'Each attachment may not exceed 20 MB.',
        ];
    }

    /**
     * Per-card Activate / Deactivate. Custom exercises write their own is_active;
     * default exercises write this therapist's visibility, never the shared row.
     *
     * @return array{ok: bool, change?: array<string, int|bool>, error?: string}
     */
    public function setExerciseActive(int $exerciseId, bool $isActive): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('setExerciseActive', 60, 60)) {
            return $this->visibilityError('Too many requests. Please wait a moment and try again.');
        }

        return $this->runVisibilityWrite(fn (): ExerciseVisibilityChangeData => app(SetExerciseVisibilityAction::class)->execute(
            new SetExerciseVisibilityData((int) auth()->id(), $exerciseId, $isActive),
        ));
    }

    /**
     * @param  list<int|string>  $exerciseIds
     * @return array{ok: bool, change?: array<string, int|bool>, error?: string}
     */
    public function setSelectedExercisesActive(array $exerciseIds, bool $isActive): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('setSelectedExercisesActive', 20, 60)) {
            return $this->visibilityError('Too many requests. Please wait a moment and try again.');
        }

        $ids = array_values(array_map('intval', array_filter($exerciseIds, 'is_numeric')));

        return $this->runVisibilityWrite(fn (): ExerciseVisibilityChangeData => app(SetExerciseVisibilityForManyAction::class)->execute(
            new SetExerciseVisibilityForManyData((int) auth()->id(), $ids, $isActive),
        ), notify: true, isActive: $isActive);
    }

    /**
     * Exact counts for the "all matching filters" confirmation modal.
     *
     * @param  array<string, mixed>  $filters
     * @return array{ok: bool, change?: array<string, int|bool>, error?: string}
     */
    public function previewFilteredExercisesActive(array $filters, bool $isActive): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('previewFilteredExercisesActive', 60, 60)) {
            return $this->visibilityError('Too many requests. Please wait a moment and try again.');
        }

        $change = app(SetExerciseVisibilityForFilterAction::class)->preview(
            (int) auth()->id(),
            ExerciseLibraryQueryData::fromPhysioInput($filters),
            $isActive,
        );

        return ['ok' => true, 'change' => $change->toArray()];
    }

    /**
     * Applies to every exercise matching the filters, not only cards on screen.
     *
     * @param  array<string, mixed>  $filters
     * @return array{ok: bool, change?: array<string, int|bool>, error?: string}
     */
    public function setFilteredExercisesActive(array $filters, bool $isActive): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('setFilteredExercisesActive', 10, 60)) {
            return $this->visibilityError('Too many requests. Please wait a moment and try again.');
        }

        return $this->runVisibilityWrite(fn (): ExerciseVisibilityChangeData => app(SetExerciseVisibilityForFilterAction::class)->execute(
            new SetExerciseVisibilityForFilterData((int) auth()->id(), ExerciseLibraryQueryData::fromPhysioInput($filters), $isActive),
        ), notify: true, isActive: $isActive);
    }

    /**
     * @param  \Closure(): ExerciseVisibilityChangeData  $write
     * @return array{ok: bool, change?: array<string, int|bool>, error?: string}
     */
    private function runVisibilityWrite(\Closure $write, bool $notify = false, bool $isActive = true): array
    {
        try {
            $change = $write();
        } catch (AuthorizationException|InvalidArgumentException $exception) {
            return $this->visibilityError($exception->getMessage());
        }

        if ($notify) {
            $count = $change->total();
            $noun = $count === 1 ? 'exercise' : 'exercises';
            $this->notifySuccess(number_format($count).' '.$noun.' '.($isActive ? 'activated.' : 'deactivated.'));
        }

        return ['ok' => true, 'change' => $change->toArray()];
    }

    /**
     * @return array{ok: false, error: string}
     */
    private function visibilityError(string $message): array
    {
        $this->notifyError($message);

        return ['ok' => false, 'error' => $message];
    }

    public function notifyClientError(string $message): void
    {
        $this->notifyError($message);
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
