<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Jobs;

use App\Domains\PatientPortal\Actions\ResendDuePatientActivationLinksAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Scheduled patient activation link resends are intentionally never gated by subscription plan features.
 */
class ResendDuePatientActivationLinksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(ResendDuePatientActivationLinksAction $action): void
    {
        $action->execute();
    }
}
