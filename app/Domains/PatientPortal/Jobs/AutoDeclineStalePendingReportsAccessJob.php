<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Jobs;

use App\Domains\PatientPortal\Actions\AutoDeclineStalePendingReportsAccessAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class AutoDeclineStalePendingReportsAccessJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const STALE_AFTER_DAYS = AutoDeclineStalePendingReportsAccessAction::STALE_AFTER_DAYS;

    public function handle(AutoDeclineStalePendingReportsAccessAction $action): void
    {
        $action->execute();
    }
}
