<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\Actions\DeleteExerciseDocumentFileAction;
use App\Domains\Exercises\Actions\UpdateExerciseAction;
use App\Domains\Exercises\Actions\UploadExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\DeleteExerciseData;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Therapists\Interface\Repositories\ITherapistUserSelectRepository;
use App\Filament\Admin\Concerns\HandlesAdminExercisePayload;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;
use UnitEnum;

class ExerciseDetails extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;
    use HandlesAdminExercisePayload;
    use WithFileUploads;

    protected static ?string $slug = 'exercise-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.pages.exercise-details';

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = null;

    public int $exerciseId = 0;

    public string $exerciseName = '';

    /**
     * Admin detail-page row produced by {@see ExerciseLibraryRowPresenter::toAdminDetailsArray()}.
     *
     * @var array<string, mixed>
     */
    public array $exercise = [];

    /**
     * @var array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>}
     */
    public array $adminExerciseFilterOptions = [];

    /**
     * @var list<array{user_id: int, label: string}>
     */
    public array $adminExerciseCreaterTherapists = [];

    /** @var array<string, mixed> */
    public array $editData = [];

    /** @var TemporaryUploadedFile|null */
    public $uploadDocument = null;

    public string $uploadCategory = 'image';

    /** @var list<array<string, mixed>> */
    public array $documents = [];

    public function mount(
        ITherapistUserSelectRepository $therapistUserSelectRepository,
        ?int $exerciseId = null,
    ): void {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->adminExerciseCreaterTherapists = $therapistUserSelectRepository->allTherapistsForAdminSelectOrderedByLabel();

        if ($exerciseId === null || $exerciseId <= 0) {
            $exerciseId = (int) request()->input('exercise_id', 0);
        }

        if ($exerciseId <= 0) {
            abort(404);
        }

        $exercise = Exercise::query()
            ->withCount(['images', 'documents', 'sessionExercises'])
            ->with([
                'createrUser:id,first_name,middle_name,last_name,email',
                'documents' => static fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
            ])
            ->find($exerciseId);

        if ($exercise === null) {
            abort(404);
        }

        $this->authorize('view', $exercise);

        $this->exerciseId = $exerciseId;
        $this->exerciseName = (string) $exercise->name;
        $this->exercise = ExerciseLibraryRowPresenter::toAdminDetailsArray($exercise);
        $this->documents = $this->mapDocuments($exercise->documents);
        $this->adminExerciseFilterOptions = $this->filterOptionsForExercise($this->exercise);
        $this->syncEditDataFromExercise();
    }

    /**
     * @return array<string, int|string>
     */
    public function adminExerciseFormLimits(): array
    {
        return $this->adminExerciseFormLimitsForView();
    }

    protected function rules(): array
    {
        $base = $this->adminExercisePayloadRules();
        $createrEdit = $this->adminExerciseCreaterRules(true);

        $rules = [];

        foreach ($base as $field => $fieldRules) {
            $rules['editData.'.$field] = $fieldRules;
        }

        foreach ($createrEdit as $field => $fieldRules) {
            $rules['editData.'.$field] = $fieldRules;
        }

        return $rules;
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'editData.')) {
            $this->validateOnly($propertyName);
        }

        if ($propertyName === 'editData.creater_type') {
            $this->syncCreaterTypeSideEffects();
        }
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->syncEditDataFromExercise();
    }

    public function resetUploadDocumentForm(): void
    {
        $this->resetValidation(['uploadDocument', 'uploadCategory']);
        $this->uploadDocument = null;
        $this->uploadCategory = 'image';
    }

    public function uploadExerciseDocument(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exercise = Exercise::query()->findOrFail($this->exerciseId);
        $this->authorize('update', $exercise);

        $this->validate([
            'uploadDocument' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
        ]);

        if (! $this->uploadDocument instanceof TemporaryUploadedFile) {
            $this->addError('uploadDocument', 'Please wait for the file to finish processing, then try again.');

            return;
        }

        try {
            $resolvedCategory = ExerciseDocumentCategoryResolver::resolve(
                (string) $this->uploadDocument->getMimeType(),
                (string) $this->uploadDocument->getClientOriginalExtension(),
            );

            app(UploadExerciseDocumentFileAction::class)->execute(new UploadExerciseDocumentFileData(
                exerciseId: $this->exerciseId,
                uploadedBy: (int) auth()->id(),
                file: $this->uploadDocument,
                category: $resolvedCategory,
                uploaderIsAdmin: true,
            ));

            $this->resetUploadDocumentForm();
            $this->refreshDocuments();
            $this->dispatch('close-upload-exercise-document-modal');
            Notification::make()->title('Attachment uploaded successfully')->success()->send();
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('uploadDocument', $exception->getMessage());
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }

    public function deleteExerciseDocument(int $documentId): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exercise = Exercise::query()->findOrFail($this->exerciseId);
        $this->authorize('update', $exercise);

        $document = app(IExerciseDocumentService::class)->findById($documentId);
        abort_unless($document !== null && (int) $document->exercise_id === $this->exerciseId, 404);

        app(DeleteExerciseDocumentFileAction::class)->execute(new DeleteExerciseDocumentData(
            documentId: $documentId,
            deletedBy: (int) auth()->id(),
        ));

        $this->refreshDocuments();
        Notification::make()->title('Attachment deleted')->success()->send();
    }

    public function updateExercise(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exercise = Exercise::query()->find($this->exerciseId);

        if ($exercise === null) {
            Notification::make()
                ->title('Exercise not found. Refresh the page.')
                ->danger()
                ->send();

            $this->dispatch('close-edit-exercise-details-modal');

            return;
        }

        $this->authorize('update', $exercise);

        try {
            $this->validate();
            $resolved = $this->validateAdminExerciseUpdatePayload($exercise, $this->editData);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        $validated = $resolved['validated'];
        $createrUserId = $resolved['resolved_user_id'];

        $dto = new UpdateExerciseData(
            id: $this->exerciseId,
            name: trim((string) $validated['name']),
            desc: $this->trimmedOrNullAdminPayload($validated['desc'] ?? null),
            instructions: $this->trimmedOrNullAdminPayload($validated['instructions'] ?? null),
            targetMuscle: $this->trimmedOrNullAdminPayload($validated['target_munscle'] ?? null),
            bodyArea: $this->trimmedOrNullAdminPayload($validated['body_area'] ?? null),
            difficultyLevel: $this->trimmedOrNullAdminPayload($validated['difficulety_klevel'] ?? null),
            equipmentNeeded: $this->trimmedOrNullAdminPayload($validated['equipment_needed'] ?? null),
            videoUrl: $this->trimmedOrNullAdminPayload($validated['video_url'] ?? null),
            userId: $createrUserId,
            isActive: (bool) $validated['is_active'],
            isDefault: (bool) $validated['is_default'],
        );

        try {
            app(UpdateExerciseAction::class)->execute($dto);
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Exercise not found. Refresh the page.')
                ->danger()
                ->send();

            $this->dispatch('close-edit-exercise-details-modal');

            return;
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title(config('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again.')
                ->danger()
                ->send();

            throw $e;
        }

        $this->refreshExerciseDetails();

        Notification::make()
            ->title('Exercise updated successfully')
            ->success()
            ->send();

        $this->dispatch('close-edit-exercise-details-modal');
        $this->dispatch('admin-exercise-details-updated', exercise: $this->exercise);
    }

    public function confirmDeleteExercise(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $exercise = Exercise::query()->find($this->exerciseId);

        if ($exercise === null) {
            Notification::make()
                ->title('Exercise not found. Refresh the page.')
                ->danger()
                ->send();

            $this->dispatch('close-delete-exercise-details-modal');

            return;
        }

        $this->authorize('delete', $exercise);

        try {
            app(DeleteExerciseAction::class)->execute(new DeleteExerciseData(id: $this->exerciseId));
        } catch (ExerciseCannotBeDeleted $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();

            $this->dispatch('close-delete-exercise-details-modal');

            return;
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Exercise not found. Refresh the page.')
                ->danger()
                ->send();

            $this->dispatch('close-delete-exercise-details-modal');

            return;
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title(config('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again.')
                ->danger()
                ->send();

            throw $e;
        }

        Notification::make()
            ->title('Exercise deleted')
            ->success()
            ->send();

        $this->redirect(Exercises::getUrl(panel: 'admin'));
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        $messages = collect($exception->errors())
            ->flatten()
            ->take(4)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    private function syncEditDataFromExercise(): void
    {
        $therapistUserIds = array_map(
            static fn (array $therapist): int => (int) $therapist['user_id'],
            $this->adminExerciseCreaterTherapists,
        );

        $this->editData = $this->editDataFromLibraryRow(
            $this->exercise,
            auth()->id() !== null ? (int) auth()->id() : null,
            $therapistUserIds,
        );
    }

    private function syncCreaterTypeSideEffects(): void
    {
        if ($this->editData['creater_type'] === 'me') {
            $this->editData['is_default'] = true;
        } elseif ($this->editData['creater_type'] === 'therapist') {
            $this->editData['is_default'] = false;
        }

        if ($this->editData['creater_type'] !== 'therapist') {
            $this->editData['creater_therapist_user_id'] = '';
        }

        if ($this->editData['creater_type'] !== 'other') {
            $this->editData['creater_other_label'] = '';
        }
    }

    private function refreshExerciseDetails(): void
    {
        $fresh = Exercise::query()
            ->withCount(['images', 'documents', 'sessionExercises'])
            ->with([
                'createrUser:id,first_name,middle_name,last_name,email',
                'documents' => static fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
            ])
            ->find($this->exerciseId);

        if ($fresh === null) {
            return;
        }

        $this->exercise = ExerciseLibraryRowPresenter::toAdminDetailsArray($fresh);
        $this->documents = $this->mapDocuments($fresh->documents);
        $this->exerciseName = (string) $fresh->name;
        $this->adminExerciseFilterOptions = $this->filterOptionsForExercise($this->exercise);
        $this->syncEditDataFromExercise();
    }

    private function refreshDocuments(): void
    {
        $this->documents = $this->mapDocuments(
            app(IExerciseDocumentService::class)->listForExercise($this->exerciseId),
        );
    }

    /**
     * @param iterable<int, ExerciseDocument> $documents
     * @return list<array<string, mixed>>
     */
    private function mapDocuments(iterable $documents): array
    {
        $rows = [];
        foreach ($documents as $document) {
            $resolvedCategory = $document->resolvedCategory();

            $rows[] = [
                'id' => (int) $document->id,
                'url' => app(IExerciseDocumentService::class)->temporaryUrl($document, $resolvedCategory !== 'image'),
                'file_name' => (string) ($document->file_name ?? 'Attachment'),
                'file_type' => (string) $document->file_type,
                'file_size' => (string) ($document->formatted_file_size ?? ''),
                'category' => $resolvedCategory,
                'is_image' => $resolvedCategory === 'image',
                'is_pdf' => $resolvedCategory === 'pdf',
            ];
        }

        return $rows;
    }

    public function getTitle(): string
    {
        return $this->exerciseName !== '' ? $this->exerciseName : 'Exercise details';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array<string, string|null>
     */
    public function getBreadcrumbs(): array
    {
        return [
            Exercises::getUrl(panel: 'admin') => 'Exercises',
            null => $this->exerciseName !== '' ? $this->exerciseName : 'Exercise details',
        ];
    }

    /**
     * Keep preset dropdown values, but include the current exercise's custom values
     * so the edit modal can select them instead of falling back to "Not specified".
     *
     * @param  array<string, mixed>  $exercise
     * @return array{body_areas: list<string>, difficulties: list<string>, target_muscles: list<string>}
     */
    private function filterOptionsForExercise(array $exercise): array
    {
        return [
            'body_areas' => ExerciseBodyAreas::mergeWithExtras(
                ($currentBodyArea = trim((string) ($exercise['body_area'] ?? ''))) !== ''
                    ? [$currentBodyArea]
                    : [],
            ),
            'difficulties' => ExerciseDifficultyLevels::mergeWithExtras(
                ($currentDifficulty = trim((string) ($exercise['difficulety_klevel'] ?? ''))) !== ''
                    ? [$currentDifficulty]
                    : [],
            ),
            'target_muscles' => ExerciseTargetMuscles::mergeWithExtras(
                ($currentTargetMuscle = trim((string) ($exercise['target_munscle'] ?? ''))) !== ''
                    ? [$currentTargetMuscle]
                    : [],
            ),
        ];
    }

    /**
     * @param  list<string>  $preset
     * @return list<string>
     */
    private function mergeCurrentValueWithPreset(array $preset, mixed $currentValue): array
    {
        $current = is_string($currentValue) ? trim($currentValue) : '';

        if ($current === '' || $current === 'Not specified' || in_array($current, $preset, true)) {
            return $preset;
        }

        $merged = $preset;
        $merged[] = $current;
        natcasesort($merged);

        return array_values($merged);
    }
}
