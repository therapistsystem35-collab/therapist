<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Listeners;

use App\Domains\Appointments\Actions\RecordReminderMessageAcceptedAction;
use App\Domains\Automation\Events\WhatsAppTemplateAccepted;

/** Meta accepted a send with a correlation id: if it is a reminder, its log row records it. */
final class RecordReminderMessageAcceptedListener
{
    public function __construct(private readonly RecordReminderMessageAcceptedAction $action) {}

    public function handle(WhatsAppTemplateAccepted $event): void
    {
        $this->action->execute($event);
    }
}
