<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Jobs;

use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Jobs\Concerns\DefersWhatsAppSends;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Throughput is the shared WhatsApp budget's job (GuardedMessageChannel): over budget, the send is
 * deferred and a delayed copy goes back on the whatsapp queue without using up a try. A permanent
 * Meta refusal fails at once; other failures retry after 60 and 300 seconds.
 */
final class SendAppointmentReminderJob implements ShouldQueue
{
    use DefersWhatsAppSends;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(
        public readonly int $appointmentId,
        public readonly string $jobId,
    ) {
        $this->onQueue(WhatsAppSendClass::Standard->queue());
    }

    public function handle(AppointmentReminderService $reminderService): void
    {
        $attempt = $this->attempts();

        try {
            $reminderService->send($this->appointmentId, $this->jobId, $attempt, $this->wasDeferred());
        } catch (WhatsAppSendDeferred $deferred) {
            if ($this->deferWhatsAppSend($deferred)) {
                $reminderService->recordDeferral($this->appointmentId, $this->jobId, $deferred);

                return;
            }

            $this->failFinally($deferred->getPrevious() ?? $deferred, $reminderService, $attempt);
        } catch (Throwable $failure) {
            $permanent = $failure instanceof MessageDeliveryException && $failure->isPermanent();

            if ($attempt < $this->tries && ! $permanent) {
                $delay = $this->backoff()[$attempt - 1];
                $this->writeLog('warning', 'Appointment reminder delivery retry scheduled.', $failure, [
                    'attempt' => $attempt,
                    'retry_in_seconds' => $delay,
                ]);
                $this->release($delay);

                return;
            }

            $this->failFinally($failure, $reminderService, $attempt);
        }
    }

    protected function freshWhatsAppSendCopy(): static
    {
        return new self($this->appointmentId, $this->jobId);
    }

    private function failFinally(Throwable $failure, AppointmentReminderService $reminderService, int $attempt): void
    {
        try {
            $reminderService->recordFinalFailure(
                $this->appointmentId,
                $this->jobId,
                $failure,
                $attempt,
            );
        } catch (Throwable $auditFailure) {
            $this->writeLog('error', 'Appointment reminder final-failure audit could not be recorded.', $auditFailure, [
                'attempt' => $attempt,
            ]);
        }

        $this->writeLog('error', 'Appointment reminder delivery failed permanently.', $failure, [
            'attempt' => $attempt,
        ]);
        $this->fail($failure);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function writeLog(
        string $level,
        string $message,
        Throwable $failure,
        array $context,
    ): void {
        try {
            Log::log($level, $message, array_merge($context, [
                'appointment_id' => $this->appointmentId,
                'exception_class' => $failure::class,
                'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
            ]));
        } catch (Throwable) {
            // Logging must never escape the queue retry boundary.
        }
    }
}
