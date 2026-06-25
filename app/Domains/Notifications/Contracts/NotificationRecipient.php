<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Contracts;

interface NotificationRecipient
{
    public function resolve(NotifiableEvent $event): ?int;
}
