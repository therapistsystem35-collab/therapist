<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Users\Models\User;

final class SendPatientActivationSmsAction
{
    public function __construct(private readonly INotificationDispatcher $dispatcher) {}

    /**
     * Delegate activation SMS sending to the dispatcher.
     * The plain-text password is passed for message body inclusion only —
     * it is never stored here.
     */
    public function execute(User $patient, string $plainTextPassword): void
    {
        $this->dispatcher->sendActivationSms($patient, $plainTextPassword);
    }
}
