<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Exceptions;

use LogicException;

final class SubscriptionPlanCannotBeDeleted extends LogicException
{
    public const DEFAULT_MESSAGE = 'This plan cannot be deleted while subscriptions are linked to it.';

    public static function subscriptionsStillLinked(): self
    {
        return new self(self::DEFAULT_MESSAGE);
    }
}
