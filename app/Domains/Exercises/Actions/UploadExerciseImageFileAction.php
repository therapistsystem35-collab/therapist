<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\UploadExerciseImageFileData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseImage;
use App\Domains\Exercises\Support\ExerciseImageUploadValidator;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Storage\DTO\StorageQuotaReservation;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Support\R2PathBuilder;
use App\Domains\Storage\Support\UploadGuard;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Owns the full "therapist uploads an exercise gallery image" workflow.
 */
final class UploadExerciseImageFileAction
{
    public function __construct(
        private readonly IStorageService $storageService,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(UploadExerciseImageFileData $data): ExerciseImage
    {
        ExerciseImageUploadValidator::validate($data->file);

        $exercise = Exercise::query()->findOrFail($data->exerciseId);

        if ($exercise->is_default) {
            throw new InvalidArgumentException('Default library exercises cannot receive custom images.');
        }

        if ((int) $exercise->user_id !== $data->therapistUserId) {
            throw new InvalidArgumentException('You can only upload images for your own exercises.');
        }

        $file = $data->file;
        $contents = (string) file_get_contents($file->getRealPath());
        $fileSize = (int) $file->getSize();

        if ($fileSize <= 0) {
            $fileSize = strlen($contents);
        }

        $therapistProfileId = $data->therapistProfileId;
        $stats = $this->storageService->getStats($therapistProfileId);
        $previousStatus = $stats['status'];
        $previousPercent = $stats['used_percent'];

        $reservation = null;
        $completed = false;

        try {
            $reservation = UploadGuard::guard(
                $therapistProfileId,
                $fileSize,
                reserveQuota: true,
            );

            $extension = strtolower((string) $file->getClientOriginalExtension());
            if ($extension === '') {
                $extension = match ((string) $file->getMimeType()) {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };
            }

            $storagePath = R2PathBuilder::exerciseImagePath(
                $data->therapistUserId,
                $data->exerciseId,
                $extension,
            );

            PatientDocumentStorage::disk()->put(
                $storagePath,
                $contents,
                'private',
            );

            $nextOrder = (int) ExerciseImage::query()
                ->where('exercise_id', $data->exerciseId)
                ->max('order_idx');

            $image = DB::transaction(static function () use ($data, $storagePath, $nextOrder): ExerciseImage {
                return ExerciseImage::query()->create([
                    'exercise_id' => $data->exerciseId,
                    'image_url' => $storagePath,
                    'order_idx' => $nextOrder + 1,
                ]);
            });

            if ($reservation instanceof StorageQuotaReservation) {
                UploadGuard::clearReservationPending($therapistProfileId);
            }

            cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
            cache()->forget('admin:storage:stats');

            $this->storageService->notifyAfterUpload(
                $therapistProfileId,
                $previousStatus,
                $previousPercent,
            );

            $this->auditLogService->log(
                'exercise.image_uploaded',
                $exercise,
                $data->therapistUserId,
                [],
                [
                    'exercise_id' => $data->exerciseId,
                    'image_id' => (int) $image->id,
                    'file_size' => $fileSize,
                    'path' => $storagePath,
                ],
            );

            $completed = true;

            return $image;
        } finally {
            if (! $completed && $reservation instanceof StorageQuotaReservation) {
                UploadGuard::release($reservation);
            }
        }
    }
}
