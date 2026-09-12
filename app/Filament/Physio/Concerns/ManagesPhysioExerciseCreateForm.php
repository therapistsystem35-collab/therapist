<?php

declare(strict_types=1);

namespace App\Filament\Physio\Concerns;

use App\Domains\Exercises\Actions\CreateExerciseAction;
use App\Domains\Exercises\Actions\UploadExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseBodyAreas;
use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
use App\Domains\Exercises\Support\ExerciseDocumentCap;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExerciseTargetMuscles;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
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

    protected function persistPhysioExerciseFromCreateForm(): Exercise
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->authorize('create', Exercise::class);

        $validated = $this->validate(
            $this->createExerciseSubmitRules(),
            $this->createExerciseFormMessages(),
        );
        $data = $validated['createData'];
        $payload = $this->prepareExercisePayload($data);

        $dto = new CreateExerciseData(
            name: trim((string) $payload['name']),
            desc: $this->trimmedOrNull(isset($payload['desc']) ? (string) $payload['desc'] : null),
            instructions: $this->trimmedOrNull(isset($payload['instructions']) ? (string) $payload['instructions'] : null),
            targetMuscle: $this->mapNotSpecifiedToNull((string) $payload['target_munscle']),
            bodyArea: $this->mapNotSpecifiedToNull((string) $payload['body_area']),
            difficultyLevel: $this->mapNotSpecifiedToNull((string) $payload['difficulety_klevel']),
            equipmentNeeded: $this->trimmedOrNull(isset($payload['equipment_needed']) ? (string) $payload['equipment_needed'] : null),
            videoUrl: $this->trimmedOrNull(isset($payload['video_url']) ? (string) $payload['video_url'] : null),
            userId: (int) auth()->id(),
            isActive: (bool) $payload['is_active'],
            isDefault: false,
        );

        return app(CreateExerciseAction::class)->execute($dto);
    }

    /**
     * @return string|null First upload error message, or null on full success / no files
     */
    protected function uploadCreateDocumentsForExercise(int $exerciseId): ?string
    {
        $files = array_values(array_filter(
            $this->createDocuments,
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
        $rules = [];
        foreach ($this->exercisePayloadRules() as $key => $ruleSet) {
            $rules['createData.'.$key] = $ruleSet;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function createExerciseFormMessages(): array
    {
        return [
            'createData.name.required' => 'Exercise name is required.',
            'createData.name.max' => 'Exercise name must be at most 255 characters.',
            'createData.desc.max' => 'Description must be at most 5000 characters.',
            'createData.instructions.max' => 'Instructions are too long.',
            'createData.video_url.url' => 'Video URL must be a valid URL.',
            'createData.video_url.max' => 'Video URL must be at most 2048 characters.',
            'createData.target_munscle.in' => 'Invalid target muscle.',
            'createData.body_area.in' => 'Invalid body area.',
            'createData.difficulety_klevel.required' => 'Please choose a difficulty level.',
            'createData.difficulety_klevel.in' => 'Invalid difficulty level.',
            'createData.equipment_needed.max' => 'Equipment field must be at most 255 characters.',
            'createData.is_active.required' => 'Please choose exercise status.',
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
