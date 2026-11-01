<?php

declare(strict_types=1);

namespace App\Domains\Automation\Exceptions;

use App\Domains\Automation\Enums\WhatsAppDeferralReason;
use RuntimeException;
use Throwable;

/**
 * A refused or failed Meta Graph API call. Carries the Graph error code (for example 131026
 * undeliverable, 132000 parameter mismatch, 190 token expired) for logs and failure labels.
 */
final class MetaWhatsAppApiException extends RuntimeException
{
    /**
     * Graph error codes a retry cannot fix: the same send fails the same way a minute later. A job that
     * meets one fails at once instead of spending its tries (Cloud API error codes reference).
     *
     *   Invalid or unreachable number:
     *     100     invalid parameter (a malformed or unknown recipient number among them)
     *     131021  recipient cannot be the sender
     *     131026  message undeliverable (not a WhatsApp user, old app, terms not accepted)
     *     131030  recipient not in the allowed list (test numbers)
     *   Policy:
     *     368     sender temporarily blocked for policy violations
     *     131031  business account locked
     *     131049  not delivered to keep ecosystem engagement healthy (per user template limit)
     *     131050  the user stopped marketing messages
     *     130472  the number is part of a Meta experiment
     *   Template or parameters rejected:
     *     131008  required parameter missing
     *     131009  parameter value not valid
     *     132000  number of parameters does not match the template
     *     132001  template does not exist in that language
     *     132005  translated text too long
     *     132007  template format character policy violated
     *     132012  parameter format does not match the template
     *     132015  template paused for low quality
     *     132016  template disabled
     *
     * Everything else (1, 2, 4, 131000, 131016, 133004, an expired token, a timeout) may pass on a
     * later try and keeps the normal retries. The throttle codes below are deferred with backoff.
     *
     * @var list<int>
     */
    public const array PERMANENT_CODES = [
        100, 131021, 131026, 131030,
        368, 131031, 131049, 131050, 130472,
        131008, 131009, 132000, 132001, 132005, 132007, 132012, 132015, 132016,
    ];

    /**
     * Graph error codes that mean "too fast": the send waits and is tried again with exponential
     * backoff (GuardedMessageChannel, DefersWhatsAppSends).
     *
     *   130429  Cloud API throughput reached
     *   131048  spam rate limit hit
     *   80007   WhatsApp Business Account rate limit
     *   131056  too many messages to the same number (pair rate limit)
     *
     * @var list<int>
     */
    public const array THROTTLE_CODES = [130429, 131048, 80007, 131056];

    private const int PAIR_RATE_CODE = 131056;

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
     * True when retrying the same send cannot succeed (PERMANENT_CODES).
     */
    public function isPermanent(): bool
    {
        return $this->graphCode !== null && in_array($this->graphCode, self::PERMANENT_CODES, true);
    }

    /**
     * True when Meta refused the send for speed (THROTTLE_CODES).
     */
    public function isThrottle(): bool
    {
        return $this->graphCode !== null && in_array($this->graphCode, self::THROTTLE_CODES, true);
    }

    /**
     * Pair rate (one number messaged too often) waits for that number only. Every other throttle
     * code is about the sender as a whole. Null when this is not a throttle.
     */
    public function throttleReason(): ?WhatsAppDeferralReason
    {
        if (! $this->isThrottle()) {
            return null;
        }

        return $this->graphCode === self::PAIR_RATE_CODE
            ? WhatsAppDeferralReason::MetaPairRate
            : WhatsAppDeferralReason::MetaThroughput;
    }

    /**
     * The same failure under another message, for a copy whose text has been redacted. The Graph
     * codes, the trace id and the HTTP status stay.
     */
    public function withMessage(string $message): self
    {
        return new self($message, $this->graphCode, $this->graphSubcode, $this->traceId, $this->httpStatus, $this->getPrevious());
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
