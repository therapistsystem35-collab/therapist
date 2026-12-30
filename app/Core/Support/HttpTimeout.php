<?php

declare(strict_types=1);

namespace App\Core\Support;

use Throwable;

/**
 * Reads the cURL details Guzzle keeps on a failed transfer (Laravel's ConnectionException carries the Guzzle
 * exception as its previous).
 */
final class HttpTimeout
{
    private const int CURLE_OPERATION_TIMEDOUT = 28;

    /**
     * True when the request timed out after the connection was made: the server had the request and was still
     * working on it. A connect timeout or a refused connection is false (the server never saw the request).
     */
    public static function afterConnect(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if (! method_exists($current, 'getHandlerContext')) {
                continue;
            }

            /** @var array<string, mixed> $context */
            $context = $current->getHandlerContext();

            return (int) ($context['errno'] ?? 0) === self::CURLE_OPERATION_TIMEDOUT
                && (float) ($context['connect_time'] ?? 0) > 0;
        }

        return false;
    }
}
