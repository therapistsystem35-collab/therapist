<?php

declare(strict_types=1);

namespace App\Domains\Automation\Exceptions;

use RuntimeException;
use Twilio\Exceptions\TwilioException;

final class MessageDeliveryException extends RuntimeException
{
    /** The message went out but the caller's own state did not save; a retry reconciles it. */
    private bool $reconcilesOnRetry = false;

    /**
     * The send succeeded and only the caller's bookkeeping failed. Never permanent: the next try
     * finds the delivered message and finishes the bookkeeping instead of sending again.
     */
    public static function afterDelivery(string $message): self
    {
        $exception = new self($message);
        $exception->reconcilesOnRetry = true;

        return $exception;
    }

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
     * (no template configured, a recipient that is not a valid international number). A Twilio error,
     * a transient Graph error or a bookkeeping failure after delivery is not permanent.
     */
    public function isPermanent(): bool
    {
        if ($this->reconcilesOnRetry) {
            return false;
        }

        $previous = $this->getPrevious();

        if ($previous instanceof MetaWhatsAppApiException) {
            return $previous->isPermanent();
        }

        return $previous === null;
    }

    /**
     * True when Meta refused the send for speed (MetaWhatsAppApiException::THROTTLE_CODES).
     */
    public function isThrottle(): bool
    {
        return $this->metaError()?->isThrottle() ?? false;
    }

    public function metaError(): ?MetaWhatsAppApiException
    {
        $previous = $this->getPrevious();

        return $previous instanceof MetaWhatsAppApiException ? $previous : null;
    }
}
