<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Listeners;

use App\Domains\Appointments\Actions\RecordReminderMessageRefusedAction;
use App\Domains\Automation\Events\WhatsAppTemplateRefused;

/** The Graph API refused a send with a correlation id: if it is a reminder, its log row records it. */
final class RecordReminderMessageRefusedListener
{
    public function __construct(private readonly RecordReminderMessageRefusedAction $action) {}

    public function handle(WhatsAppTemplateRefused $event): void
    {
        $this->action->execute($event);
    }
}
