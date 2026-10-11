<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\Actions\UploadExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Requests\ExerciseFormRules;
use App\Domains\Exercises\Support\ExerciseDocumentCap;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExercisePayloadNormalizer;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Filament\Concerns\ProvidesExerciseCatalogOptions;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Shared create-exercise form state and validation for Physio Livewire surfaces.
 *
 * Requires {@see HandlesPhysioExerciseWrite} and {@see \App\Filament\Concerns\NotifiesWithFilament}
 * on the consuming component, plus {@see \Livewire\WithFileUploads}.
 */
trait ManagesPhysioExerciseCreateForm
{
    use ProvidesExerciseCatalogOptions;

    /**
     * @var array{
     *   name: string,
     *   desc: string,
     *   instructions: string,
     *   video_url: string,
     *   target_munscle: string,
     *   body_area: string,
     *   difficulety_klevel: string,
     *   equipment_needed: string,
     *   is_active: bool
     * }
     */
    public array $createData = [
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
     * @var list<TemporaryUploadedFile>|array<int, mixed>
     */
    public array $createDocuments = [];

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->createData = [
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
        $this->createDocuments = [];
        $this->dispatch('attachments-reset');
    }

    protected function validateCreateExerciseProperty(string $propertyName): bool
    {
        if (str_starts_with($propertyName, 'createDocuments')) {
            $this->validateOnly($propertyName, $this->createExerciseDocumentRules(), $this->createExerciseFormMessages());

            return true;
        }

        if (! str_starts_with($propertyName, 'createData.')) {
            return false;
        }

        $this->validateOnly($propertyName, $this->createExerciseFieldRules(), $this->createExerciseFormMessages());

        return true;
    }

    /**
     * Null when the create rate limit was hit (the therapist has been told).
     */
    protected function persistPhysioExerciseFromCreateForm(): ?Exercise
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        if (! ExerciseRateLimiter::attemptLivewire('createExercise', 30, 60)) {
            $this->notifyError('Too many exercise create requests. Please wait a moment and try again.');

            return null;
        }

        $this->authorize('create', Exercise::class);

        $validated = $this->validate(
            $this->createExerciseSubmitRules(),
            $this->createExerciseFormMessages(),
        );
        $data = $validated['createData'];
        $payload = $this->prepareExercisePayload($data);

        $dto = ExercisePayloadNormalizer::toCreateData(
            $payload,
            userId: (int) auth()->id(),
            isDefault: false,
        );

        return app(CreateExerciseAction::class)->execute($dto);
    }

    /**
     * Uploads the given temporary files as attachments of an exercise (create and library edit).
     *
     * @param  array<int, mixed>  $uploads
     * @return string|null First upload error message, or null on full success / no files
     */
    protected function uploadDocumentsForExercise(int $exerciseId, array $uploads): ?string
    {
        $files = array_values(array_filter(
            $uploads,
            static fn (mixed $file): bool => $file instanceof TemporaryUploadedFile,
        ));

        if ($files === []) {
            return null;
        }

        $therapistProfile = auth()->user()?->therapistProfile;
        if ($therapistProfile === null) {
            return 'Therapist profile is required to upload attachments.';
        }

        $uploadAction = app(UploadExerciseDocumentFileAction::class);
        $uploadedBy = (int) auth()->id();
        $therapistProfileId = (int) $therapistProfile->id;

        foreach ($files as $file) {
            $category = ExerciseDocumentCategoryResolver::resolve(
                (string) $file->getMimeType(),
                (string) $file->getClientOriginalExtension(),
            );

            try {
                $uploadAction->execute(new UploadExerciseDocumentFileData(
                    exerciseId: $exerciseId,
                    uploadedBy: $uploadedBy,
                    file: $file,
                    category: $category,
                    uploaderIsAdmin: false,
                    therapistProfileId: $therapistProfileId,
                ));
            } catch (StorageQuotaExceededException|UploadRateLimitException|InvalidArgumentException $exception) {
                return $exception->getMessage();
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function createExerciseFieldRules(): array
    {
        return ExerciseFormRules::withPrefix($this->exercisePayloadRules(), 'createData');
    }

    /**
     * @return array<string, string>
     */
    protected function createExerciseFormMessages(): array
    {
        return [
            ...ExerciseFormRules::messages('createData'),
            'createDocuments.max' => 'You can attach at most '.ExerciseDocumentCap::MAX_FILES_PER_EXERCISE.' files.',
            'createDocuments.*.file' => 'Each attachment must be a valid file.',
            'createDocuments.*.mimes' => 'Only PDF, JPEG, PNG, and WebP files are allowed.',
            'createDocuments.*.max' => 'Each attachment may not exceed 20 MB.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function createExerciseDocumentRules(): array
    {
        return [
            'createDocuments' => ['nullable', 'array', 'max:'.ExerciseDocumentCap::MAX_FILES_PER_EXERCISE],
            'createDocuments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function createExerciseSubmitRules(): array
    {
        return array_merge($this->createExerciseFieldRules(), $this->createExerciseDocumentRules());
    }
}
