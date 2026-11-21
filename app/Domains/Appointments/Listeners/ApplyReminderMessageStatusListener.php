<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Listeners;

use App\Domains\Appointments\Actions\ApplyReminderMessageStatusAction;
use App\Domains\Automation\Events\WhatsAppStatusReceived;

/** A Meta delivery status arrived: if it is for a reminder, its timeline records it. */
final class ApplyReminderMessageStatusListener
{
    public function __construct(private readonly ApplyReminderMessageStatusAction $action) {}

    public function handle(WhatsAppStatusReceived $event): void
    {
        $this->action->execute($event);
    }
}
