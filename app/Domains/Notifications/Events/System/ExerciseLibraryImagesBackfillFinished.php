<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\ProvidesNotificationMetadata;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class ExerciseLibraryImagesBackfillFinished implements NotifiableEvent, ProvidesNotificationMetadata
{
    public function __construct(
        public readonly int $requestedByUserId,
        public readonly int $fromUserId,
        public readonly int $queuedExerciseCount,
        public readonly int $failedJobs,
        public readonly string $exercisesUrl,
    ) {}

    public function getType(): NotificationType
    {
        return SystemNotificationType::EXERCISE_LIBRARY_IMAGES_BACKFILL_FINISHED;
    }

    public function getContextUserId(): int
    {
        return $this->requestedByUserId;
    }

    public function getFromUserId(): int
    {
        return $this->fromUserId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return [
            'queued_exercise_count' => $this->queuedExerciseCount,
            'failed_jobs' => $this->failedJobs,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getMetadata(): array
    {
        return [
            'action_url' => $this->exercisesUrl,
        ];
    }
}
