<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Exercises\Actions\DeleteExerciseDocumentFileAction;
use App\Domains\Exercises\Actions\UploadExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Presenters\ExerciseLibraryRowPresenter;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\HandlesPhysioExerciseWrite;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class ExerciseDetails extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;
    use HandlesPhysioExerciseWrite;
    use NotifiesWithFilament;
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'exercises/details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.pages.exercise-details';

    public ?int $exerciseId = null;

    /**
     * Row shape from {@see ExerciseLibraryRowPresenter} for the details UI.
     *
     * @var array<string, mixed>
     */
    public array $exercise = [];

    /** @var TemporaryUploadedFile|null */
    public $uploadDocument = null;

    /** @deprecated Compatibility bridge for pre-unification Livewire clients. */
    public $uploadImage = null;

    public string $uploadCategory = 'image';

    /**
     * Gallery slides with temporary signed URLs.
     *
     * @var list<array{id: int, url: string, order_idx: int}>
     */
    public array $documents = [];

    /**
     * @var array{
     *   name: string,
     *   desc: string,
     *   instructions: string,
     *   target_munscle: string,
     *   body_area: string,
     *   difficulety_klevel: string,
     *   equipment_needed: string,
     *   is_active: bool
     * }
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

    public function mount(): void
    {
        $exerciseId = (int) request()->query('exercise', 0);

        if ($exerciseId <= 0) {
            abort(404);
        }

        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $exercise = Exercise::query()
            ->with([
                'documents' => static fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
            ])
            ->withCount('sessionExercises')
            ->find($exerciseId);

        if ($exercise === null || ! auth()->user()->can('view', $exercise)) {
            abort(404);
        }

        $therapistUserId = (int) auth()->id();

        $this->exerciseId = $exerciseId;
        $this->exercise = ExerciseLibraryRowPresenter::toPhysioLibraryArray($exercise, $therapistUserId);
        $this->documents = $this->mapDocuments($exercise->documents);

        $this->resetEditForm();
    }

    public function resetUploadDocumentForm(): void
    {
        $this->resetValidation(['uploadDocument', 'uploadImage', 'uploadCategory']);
        $this->uploadDocument = null;
        $this->uploadImage = null;
        $this->uploadCategory = 'image';
    }

    /** @deprecated Use resetUploadDocumentForm(). */
    public function resetUploadImageForm(): void
    {
        $this->resetUploadDocumentForm();
    }

    /** @deprecated Compatibility entry point; now uses unified exercise_documents. */
    public function uploadExerciseImage(): void
    {
        $this->uploadDocument = $this->uploadImage;
        $this->uploadCategory = 'image';
        $this->uploadExerciseDocument();
    }

    public function uploadExerciseDocument(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            $this->notifyError('Exercise not found.');

            return;
        }

        $exercise = Exercise::query()->findOrFail($this->exerciseId);
        $this->authorize('update', $exercise);

        $this->validate(
            [
                'uploadDocument' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
            ],
            [
                'uploadDocument.required' => 'Please choose a file to upload.',
                'uploadDocument.mimes' => 'Only PDF, JPEG, PNG, and WebP files are allowed.',
                'uploadDocument.max' => 'File size may not exceed 25MB.',
            ],
        );

        if (! $this->uploadDocument instanceof TemporaryUploadedFile) {
            $message = 'Please wait for the file to finish processing, then try again.';
            $this->notifyError($message);
            $this->addError('uploadDocument', $message);

            return;
        }

        $therapistProfile = auth()->user()?->therapistProfile;
        if ($therapistProfile === null) {
            abort(403);
        }

        try {
            $resolvedCategory = ExerciseDocumentCategoryResolver::resolve(
                (string) $this->uploadDocument->getMimeType(),
                (string) $this->uploadDocument->getClientOriginalExtension(),
            );

            app(UploadExerciseDocumentFileAction::class)->execute(
                new UploadExerciseDocumentFileData(
                    exerciseId: $this->exerciseId,
                    uploadedBy: (int) auth()->id(),
                    therapistProfileId: (int) $therapistProfile->id,
                    file: $this->uploadDocument,
                    category: $resolvedCategory,
                    uploaderIsAdmin: false,
                ),
            );

            $this->resetUploadDocumentForm();
            $this->refreshDocuments();
            $this->dispatch('close-upload-exercise-document-modal');
            $this->dispatch('close-upload-exercise-image-modal');
            $this->dispatch('exercise-documents-updated');
            $this->notifySuccess('Attachment uploaded successfully.');
        } catch (StorageQuotaExceededException|UploadRateLimitException|InvalidArgumentException $exception) {
            $this->notifyError($exception->getMessage());
            $this->addError('uploadDocument', $exception->getMessage());
        }
    }

    public function deleteExerciseDocument(int $documentId): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $exercise = Exercise::query()->findOrFail((int) $this->exerciseId);
        $this->authorize('update', $exercise);

        $document = app(IExerciseDocumentService::class)->findById($documentId);
        abort_unless($document !== null && (int) $document->exercise_id === (int) $this->exerciseId, 404);

        app(DeleteExerciseDocumentFileAction::class)->execute(new DeleteExerciseDocumentData(
            documentId: $documentId,
            deletedBy: (int) auth()->id(),
        ));

        $this->refreshDocuments();
        $this->notifySuccess('Attachment deleted.');
    }

    private function refreshDocuments(): void
    {
        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            $this->documents = [];

            return;
        }

        $this->documents = $this->mapDocuments(
            app(IExerciseDocumentService::class)->listForExercise($this->exerciseId),
        );
    }

    /**
     * @param  iterable<int, ExerciseDocument>  $documents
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
        $name = isset($this->exercise['name']) ? (string) $this->exercise['name'] : '';

        return $name !== '' ? $name : 'Exercise details';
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
        $name = isset($this->exercise['name']) ? (string) $this->exercise['name'] : '';

        return [
            Exercises::getUrl(panel: 'physio') => 'Exercises',
            null => $name !== '' ? $name : 'Exercise details',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, exercise?: array<string, mixed>, error?: string}
     */
    public function updateExercise(array $payload): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        return $this->updatePhysioExercise($this->exerciseId, $payload);
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (! str_starts_with($propertyName, 'editData.')) {
            return;
        }

        $this->validateOnly($propertyName, $this->editOnlyRules(), $this->messages());
    }

    public function updateExerciseFromForm(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            return;
        }

        $validated = $this->validate($this->editOnlyRules(), $this->messages());
        $result = $this->updatePhysioExercise($this->exerciseId, $validated['editData']);

        if (! ($result['ok'] ?? false)) {
            return;
        }

        if (isset($result['exercise']) && is_array($result['exercise'])) {
            $this->exercise = $result['exercise'];
        }

        $this->resetEditForm();
        $this->dispatch('close-edit-exercise-modal');
    }

    /**
     * @return array{ok: bool, redirect?: string, message?: string, error?: string}
     */
    public function deleteExercise(): array
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            $this->notifyError('Exercise not found.');

            return ['ok' => false, 'error' => 'Exercise not found.'];
        }

        return $this->deletePhysioExercise($this->exerciseId);
    }

    public function deleteExerciseAndRedirect(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist() || auth()->user()?->isAdmin(), 403);

        if ($this->exerciseId === null || $this->exerciseId <= 0) {
            $this->notifyError('Exercise not found.');

            return;
        }

        $result = $this->deletePhysioExercise($this->exerciseId);

        if (! ($result['ok'] ?? false)) {
            return;
        }

        $this->dispatch('close-delete-exercise-modal');
        $this->redirect(Exercises::getUrl(panel: 'physio'));
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editData = [
            'name' => (string) ($this->exercise['name'] ?? ''),
            'desc' => (string) ($this->exercise['desc'] ?? ''),
            'instructions' => (string) ($this->exercise['instructions'] ?? ''),
            'video_url' => (string) ($this->exercise['video_url'] ?? ''),
            'target_munscle' => (string) ($this->exercise['target_munscle'] ?? 'Not specified'),
            'body_area' => (string) ($this->exercise['body_area'] ?? 'Not specified'),
            'difficulety_klevel' => (string) ($this->exercise['difficulety_klevel'] ?? 'Not specified'),
            'equipment_needed' => (string) ($this->exercise['equipment_needed'] ?? ''),
            'is_active' => (bool) ($this->exercise['is_active'] ?? true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'uploadDocument' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
            'uploadCategory' => ['required', 'in:image,pdf,document'],
        ];
        foreach ($this->exercisePayloadRules() as $key => $ruleSet) {
            $rules['editData.'.$key] = $ruleSet;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'editData.name.required' => 'Exercise name is required.',
            'editData.name.max' => 'Exercise name must be at most 255 characters.',
            'editData.desc.max' => 'Description must be at most 5000 characters.',
            'editData.instructions.max' => 'Instructions are too long.',
            'editData.video_url.url' => 'Video URL must be a valid URL.',
            'editData.video_url.max' => 'Video URL must be at most 2048 characters.',
            'editData.target_munscle.in' => 'Invalid target muscle.',
            'editData.body_area.in' => 'Invalid body area.',
            'editData.difficulety_klevel.required' => 'Please choose a difficulty level.',
            'editData.difficulety_klevel.in' => 'Invalid difficulty level.',
            'editData.equipment_needed.max' => 'Equipment field must be at most 255 characters.',
            'editData.is_active.required' => 'Please choose exercise status.',
            'uploadDocument.mimes' => 'Only PDF, JPEG, PNG, and WebP files are allowed.',
            'uploadDocument.max' => 'File size may not exceed 25MB.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function editOnlyRules(): array
    {
        return array_filter(
            $this->rules(),
            static fn (string $key): bool => str_starts_with($key, 'editData.'),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
