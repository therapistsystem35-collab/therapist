<?php

declare(strict_types=1);

namespace App\Core\Auth\Jobs;

use App\Core\Auth\Actions\SendLoginReadyMessageAction;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Users\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class SendLoginReadyWhatsAppJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        public readonly int $userId,
    ) {
        $this->onQueue(WhatsAppSendClass::Standard->queue());
    }

    public function handle(SendLoginReadyMessageAction $action): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        $action->execute($user);
    }

    public function failed(Throwable $exception): void
    {
        try {
            SystemErrorReporter::report('auth.login_ready_whatsapp_job_failed', 'error', [
                'user_id' => $this->userId,
                'exception_class' => $exception::class,
                'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
            ], $exception);
        } catch (Throwable) {
            // Logging must never escape the failed-job boundary.
        }
    }
}
