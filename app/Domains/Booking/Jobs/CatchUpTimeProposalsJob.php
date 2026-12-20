<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Domains\Booking\Actions\CatchUpOverdueTimeProposalsAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Every minute: re-queues the proposal sends that are overdue. Exits at once while the feature flag is off. */
final class CatchUpTimeProposalsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function handle(CatchUpOverdueTimeProposalsAction $action): void
    {
        if (! (bool) config('booking.enabled')) {
            return;
        }

        $action->execute();
    }
}
