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

    /**
     * True when sending the same message again cannot succeed: Meta refused it with a permanent Graph
     * code (MetaWhatsAppApiException::PERMANENT_CODES), or it was refused before any provider call
     * (no template configured, a recipient that is not a valid international number). A Twilio error or
     * a transient Graph error is not permanent.
     */
    public function isPermanent(): bool
    {
        $previous = $this->getPrevious();

        if ($previous instanceof MetaWhatsAppApiException) {
            return $previous->isPermanent();
        }

        return $previous === null;
    }
}
