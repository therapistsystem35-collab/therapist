<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Presenters;

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Support\ExerciseImageStorage;
use App\Domains\Exercises\Support\ExerciseVisibilityResolver;
use App\Domains\Storage\Support\PatientDocumentStorage;
use Throwable;

/**
 * Maps an Exercise model to the shape consumed by the physio exercises UI (matches {@see Exercise} table columns).
 *
 * @return array<string, mixed>
 */
final class ExerciseLibraryRowPresenter
{
    public static function toArray(Exercise $exercise): array
    {
        return [
            'id' => $exercise->getKey(),
            'name' => $exercise->name,
            'desc' => (string) ($exercise->desc ?? ''),
            'instructions' => (string) ($exercise->instructions ?? ''),
            'video_url' => (string) ($exercise->video_url ?? ''),
            'target_munscle' => (string) ($exercise->target_munscle ?? ''),
            'body_area' => (string) ($exercise->body_area ?? ''),
            'difficulety_klevel' => (string) ($exercise->difficulety_klevel ?? ''),
            'equipment_needed' => (string) ($exercise->equipment_needed ?? ''),
        ];
    }

    /**
     * Physio exercises grid / JSON library row.
     *
     * @return array<string, mixed>
     */
    public static function toPhysioLibraryArray(Exercise $exercise, int $therapistUserId): array
    {
        $row = self::toArray($exercise);

        unset($row['desc'], $row['instructions']);

        $isDefault = (bool) $exercise->is_default;
        $ownerUserId = $exercise->user_id !== null ? (int) $exercise->user_id : null;
        $isOwn = $ownerUserId !== null && $ownerUserId === $therapistUserId;

        // Per-therapist effective state when the resolver column was selected;
        // for default rows this is the therapist's visibility, never the platform flag.
        $effective = $exercise->getAttribute(ExerciseVisibilityResolver::EFFECTIVE_ACTIVE_ALIAS);
        $isActive = $effective !== null ? (bool) $effective : (bool) $exercise->is_active;

        $row['is_default'] = $isDefault;
        $row['is_active'] = $isActive;
        $row['user_id'] = $ownerUserId;
        $row['is_own'] = $isOwn;
        $row['can_toggle_active'] = $isDefault || $isOwn;
        $row['can_edit'] = ! $isDefault && $isOwn;
        $row['can_pin'] = ! $isDefault && $isOwn;
        $row['is_pinned'] = (bool) ($exercise->is_pinned ?? false);
        $sessionExerciseCount = (int) ($exercise->session_exercises_count ?? 0);
        $row['session_exercise_count'] = $sessionExerciseCount;
        $row['can_delete'] = $row['can_edit'] && $sessionExerciseCount === 0;
        $row['library_label'] = null;
        $row['library_label_text'] = null;

        if ($isDefault) {
            $row['library_label'] = 'default_library';
            $row['library_label_text'] = 'Default library';
        } elseif (! $isActive && $isOwn) {
            $row['library_label'] = 'inactive';
            $row['library_label_text'] = 'Inactive';
        }

        $row['cover_url'] = self::resolveCoverUrl($exercise);

        return $row;
    }

    private static function resolveCoverUrl(Exercise $exercise): ?string
    {
        if (! $exercise->relationLoaded('coverImageDocument')) {
            return null;
        }

        $document = $exercise->coverImageDocument;
        if (! $document instanceof ExerciseDocument || ! $document->isImage()) {
            return null;
        }

        $path = PatientDocumentStorage::normalizePath((string) $document->file_path);
        if ($path === '') {
            return null;
        }

        try {
            return ExerciseImageStorage::cachedListCoverUrl($path);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function toAdminLibraryArray(Exercise $exercise): array
    {
        $row = self::toArray($exercise);

        unset($row['desc'], $row['instructions']);

        $row['is_active'] = (bool) $exercise->is_active;
        $row['is_default'] = (bool) $exercise->is_default;
        $row['images_count'] = (int) ($exercise->images_count ?? 0);
        $row['documents_count'] = (int) ($exercise->documents_count ?? 0);
        $row['cover_url'] = self::resolveCoverUrl($exercise);
        $row['user_id'] = $exercise->user_id !== null ? (int) $exercise->user_id : null;
        $sessionExerciseCount = (int) ($exercise->session_exercises_count ?? 0);
        $row['session_exercise_count'] = $sessionExerciseCount;
        $row['can_delete'] = $sessionExerciseCount === 0;
        $row['creater_owner_label'] = null;
        if ($row['user_id'] !== null) {
            $owner = $exercise->relationLoaded('createrUser') ? $exercise->createrUser : null;
            if ($owner !== null) {
                $displayName = trim($owner?->fullName() ?? '');
                $email = (string) ($owner->email ?? '');
                $row['creater_owner_label'] = $displayName !== '' && $email !== ''
                    ? $displayName.' · '.$email
                    : ($email !== '' ? $email : 'User #'.$row['user_id']);
            } else {
                $row['creater_owner_label'] = 'User #'.$row['user_id'];
            }
        }

        return $row;
    }

    /**
     * Detail-page shape for the admin Exercise details view. Includes everything
     * {@see self::toAdminLibraryArray()} returns plus long text and audit timestamps.
     *
     * @return array<string, mixed>
     */
    public static function toAdminDetailsArray(Exercise $exercise): array
    {
        $row = self::toAdminLibraryArray($exercise);

        $row['desc'] = (string) ($exercise->desc ?? '');
        $row['instructions'] = (string) ($exercise->instructions ?? '');
        $row['video_url'] = (string) ($exercise->video_url ?? '');
        $row['created_at'] = $exercise->created_at?->toIso8601String();
        $row['updated_at'] = $exercise->updated_at?->toIso8601String();

        return $row;
    }

    /**
     * Detail-page shape for the physio Exercise details view.
     *
     * @return array<string, mixed>
     */
    public static function toPhysioDetailsArray(Exercise $exercise, int $therapistUserId): array
    {
        $row = self::toPhysioLibraryArray($exercise, $therapistUserId);

        $row['desc'] = (string) ($exercise->desc ?? '');
        $row['instructions'] = (string) ($exercise->instructions ?? '');
        $row['video_url'] = (string) ($exercise->video_url ?? '');

        return $row;
    }
}
