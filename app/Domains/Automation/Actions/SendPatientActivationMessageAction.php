<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Users\Models\User;

final class SendPatientActivationMessageAction
{
    public function __construct(private readonly INotificationDispatcher $dispatcher) {}

    public function execute(User $patient, string $activationUrl): void
    {
        $this->dispatcher->sendActivationMessage($patient, $activationUrl);
    }
}
