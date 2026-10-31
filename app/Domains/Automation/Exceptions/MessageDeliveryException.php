<?php

declare(strict_types=1);

namespace App\Domains\Automation\Exceptions;

use RuntimeException;
use Twilio\Exceptions\TwilioException;

final class MessageDeliveryException extends RuntimeException
{
    /**
     * True when the provider itself refused or failed the call (Twilio or Meta), as opposed to
     * missing configuration or a bad number caught before the call.
     */
    public function providerRejected(): bool
    {
        $previous = $this->getPrevious();

        return $previous instanceof TwilioException || $previous instanceof MetaWhatsAppApiException;
    }
}
