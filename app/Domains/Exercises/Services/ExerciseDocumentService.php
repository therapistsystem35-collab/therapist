<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Services;

use App\Domains\Exercises\DTO\CreateExerciseDocumentData;
use App\Domains\Exercises\Interface\Repositories\IExerciseDocumentRepository;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Storage\Support\ContentDispositionFilename;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use RuntimeException;

final class ExerciseDocumentService implements IExerciseDocumentService
{
    public const int MAX_FILES_PER_EXERCISE = 5;

    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
        private readonly IExerciseDocumentRepository $documentRepository,
        private readonly IPatientPortalRepository $patientPortalRepository,
    ) {}

    public function exerciseForUpload(int $exerciseId, int $uploadedBy, bool $uploaderIsAdmin): Exercise
    {
        $exercise = $this->exerciseRepository->findById($exerciseId);
        if ($exercise === null) {
            throw new InvalidArgumentException('Exercise not found.');
        }

        if (! $uploaderIsAdmin && ($exercise->is_default || (int) $exercise->user_id !== $uploadedBy)) {
            throw new InvalidArgumentException('You can only manage attachments for your own custom exercises.');
        }

        return $exercise;
    }

    public function create(CreateExerciseDocumentData $data): ExerciseDocument
    {
        if (! in_array($data->category, ExerciseDocument::CATEGORIES, true)) {
            throw new InvalidArgumentException('Invalid exercise attachment category.');
        }

        if ($this->exerciseRepository->findByIdForUpdate($data->exerciseId) === null) {
            throw new InvalidArgumentException('Exercise not found.');
        }

        if ($this->documentRepository->countForExercise($data->exerciseId) >= self::MAX_FILES_PER_EXERCISE) {
            throw new InvalidArgumentException('An exercise can have at most 5 attachments.');
        }

        return $this->documentRepository->create([
            'exercise_id' => $data->exerciseId,
            'uploaded_by' => $data->uploadedBy,
            'file_path' => $data->filePath,
            'file_name' => $data->fileName,
            'file_type' => $data->fileType,
            'file_size' => $data->fileSize,
            'formatted_file_size' => $data->formattedFileSize,
            'file_hash' => $data->fileHash,
            'category' => $data->category,
        ]);
    }

    public function findById(int $id): ?ExerciseDocument
    {
        return $this->documentRepository->findById($id);
    }

    public function listForExercise(int $exerciseId): Collection
    {
        return $this->documentRepository->listForExercise($exerciseId);
    }

    public function delete(ExerciseDocument $document): void
    {
        $this->documentRepository->delete($document);
    }

    public function findDuplicatePath(int $uploadedBy, string $fileHash): ?string
    {
        return $this->documentRepository->findPathByHashForUploader($uploadedBy, $fileHash);
    }

    public function countPathReferences(string $filePath): int
    {
        return $this->documentRepository->countPathReferences($filePath);
    }

    public function temporaryUrl(ExerciseDocument $document, bool $download = true): string
    {
        $path = PatientDocumentStorage::normalizePath((string) $document->file_path);
        if ($path === '' || ! PatientDocumentStorage::disk()->exists($path)) {
            throw new RuntimeException('Exercise attachment file not found in storage.');
        }

        $options = $download
            ? ['ResponseContentDisposition' => ContentDispositionFilename::attachment((string) $document->file_name)]
            : [];

        return PatientDocumentStorage::disk()->temporaryUrl($path, now()->addMinutes(5), $options);
    }

    public function temporaryUrlForPatient(
        int $documentId,
        int $authenticatedUserId,
        int $patientId,
        int $injuryId,
        bool $download = true,
    ): string {
        if (! $this->patientPortalRepository->userOwnsPatient($authenticatedUserId, $patientId)) {
            throw new InvalidArgumentException('You are not authorized to access this attachment.');
        }

        $document = $this->documentRepository->findById($documentId);
        if ($document === null || ! $this->documentRepository->isAssignedToInjury($documentId, $injuryId)) {
            throw new InvalidArgumentException('Exercise attachment not found for this case.');
        }

        return $this->temporaryUrl($document, $download);
    }
}
