<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Listeners;

use App\Domains\Exercises\Interface\Services\IExerciseShareService;
use App\Domains\Sessions\Events\SessionExerciseRemoving;

/**
 * The printed Play animation link of a removed exercise stops working. Sync on
 * purpose: it runs before the row is deleted, inside the caller's transaction.
 */
final class RevokeShareTokenOnSessionExerciseRemovingListener
{
    public function __construct(
        private readonly IExerciseShareService $shareService,
    ) {}

    public function handle(SessionExerciseRemoving $event): void
    {
        $this->shareService->revoke($event->sessionExerciseId);
    }
}
