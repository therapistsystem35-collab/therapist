<?php

declare(strict_types=1);

namespace App\Domains\Automation\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A refused or failed Meta Graph API call. Carries the Graph error code (for example 131026
 * undeliverable, 132000 parameter mismatch, 190 token expired) for logs and failure labels.
 */
final class MetaWhatsAppApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $graphCode = null,
        public readonly ?int $graphSubcode = null,
        public readonly ?string $traceId = null,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $graphCode ?? 0, $previous);
    }

    /**
     * @param  array<string, mixed>  $error  the Graph "error" object
     */
    public static function fromGraphError(int $httpStatus, array $error): self
    {
        $code = isset($error['code']) && is_numeric($error['code']) ? (int) $error['code'] : null;
        $subcode = isset($error['error_subcode']) && is_numeric($error['error_subcode']) ? (int) $error['error_subcode'] : null;
        $message = trim((string) ($error['message'] ?? ''));
        $details = trim((string) ($error['error_data']['details'] ?? ''));

        return new self(
            sprintf(
                'Meta Graph API error %s (HTTP %d): %s',
                $code !== null ? (string) $code : 'unknown',
                $httpStatus,
                $message !== '' ? $message.($details !== '' ? ' '.$details : '') : 'no message',
            ),
            $code,
            $subcode,
            isset($error['fbtrace_id']) ? (string) $error['fbtrace_id'] : null,
            $httpStatus,
        );
    }
}
