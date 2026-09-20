<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Events\System;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\ProvidesNotificationMetadata;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;

final class ExerciseLibraryImportFinished implements NotifiableEvent, ProvidesNotificationMetadata
{
    public function __construct(
        public readonly int $requestedByUserId,
        public readonly int $fromUserId,
        public readonly int $queuedSourceCount,
        public readonly int $failedJobs,
        public readonly string $exercisesUrl,
    ) {}

    public function getType(): NotificationType
    {
        return SystemNotificationType::EXERCISE_LIBRARY_IMPORT_FINISHED;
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
            'queued_source_count' => $this->queuedSourceCount,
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
