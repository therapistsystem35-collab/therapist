<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Exceptions;

use DomainException;

/** A recent Whish link for another purchase is still open; it can be continued at `collectUrl`. */
final class PaymentInProgressException extends DomainException
{
    public function __construct(string $message, public readonly string $collectUrl)
    {
        parent::__construct($message);
    }
}
