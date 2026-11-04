<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Listeners;

use App\Domains\Appointments\Actions\RecordReminderButtonReplyAction;
use App\Domains\Automation\Events\WhatsAppButtonReplied;

/** A button tap answered one of our messages: if it is a reminder, its timeline records it. */
final class RecordReminderButtonReplyListener
{
    public function __construct(private readonly RecordReminderButtonReplyAction $action) {}

    public function handle(WhatsAppButtonReplied $event): void
    {
        $this->action->execute($event);
    }
}
