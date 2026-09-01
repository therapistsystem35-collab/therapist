<?php

declare(strict_types=1);

namespace App\Core\Logging;

use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Logger as MonologLogger;
use UnexpectedValueException;

final class TapRedactingLogChannel
{
    public function __invoke(IlluminateLogger $logger): void
    {
        self::monolog($logger)->pushProcessor(new LogBullRedactionProcessor());
    }

    public static function monolog(IlluminateLogger $logger): MonologLogger
    {
        $inner = $logger->getLogger();

        while ($inner instanceof IlluminateLogger) {
            $inner = $inner->getLogger();
        }

        if (! $inner instanceof MonologLogger) {
            throw new UnexpectedValueException(sprintf(
                'Log redaction tap expected an underlying %s instance, got %s.',
                MonologLogger::class,
                is_object($inner) ? $inner::class : get_debug_type($inner),
            ));
        }

        return $inner;
    }
}
