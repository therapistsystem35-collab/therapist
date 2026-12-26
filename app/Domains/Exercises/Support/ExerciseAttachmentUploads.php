<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Exercises\Actions\UploadExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

/**
 * The attachments sent with a new physio exercise. The exercise is already saved, so a refused file
 * (quota, rate limit, bad file) stops the uploads and comes back as a warning instead of an error.
 */
final class ExerciseAttachmentUploads
{
    /**
     * @param  array<int, mixed>|UploadedFile|null  $files
     * @return string|null the reason the uploads stopped, or null when every file was stored
     */
    public static function storeForTherapist(int $exerciseId, User $therapist, array|UploadedFile|null $files): ?string
    {
        $uploads = $files instanceof UploadedFile ? [$files] : ($files ?? []);
        if ($uploads === []) {
            return null;
        }

        $profile = $therapist->therapistProfile;
        if ($profile === null) {
            return 'Therapist profile is required to upload attachments.';
        }

        $action = app(UploadExerciseDocumentFileAction::class);

        foreach ($uploads as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            try {
                $action->execute(new UploadExerciseDocumentFileData(
                    exerciseId: $exerciseId,
                    uploadedBy: (int) $therapist->id,
                    file: $file,
                    category: ExerciseDocumentCategoryResolver::resolve((string) $file->getMimeType(), (string) $file->getClientOriginalExtension()),
                    uploaderIsAdmin: false,
                    therapistProfileId: (int) $profile->id,
                ));
            } catch (StorageQuotaExceededException|UploadRateLimitException|InvalidArgumentException $exception) {
                return $exception->getMessage();
            }
        }

        return null;
    }
}
