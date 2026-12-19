<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Booking\Actions\SendBookingTimeProposalAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sends the one proposal WhatsApp once its delay is over. It carries the draft's version: a job for a draft that
 * was edited, sent or withdrawn since does nothing (SendBookingTimeProposalAction).
 */
final class SendBookingTimeProposalJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $version,
    ) {
        $this->onQueue(WhatsAppSendClass::Standard->queue());
        $this->afterCommit();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30];
    }

    public function handle(SendBookingTimeProposalAction $send): void
    {
        $send->execute($this->bookingRequestId, $this->version);
    }
}
