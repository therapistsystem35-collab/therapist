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
        $monolog = $logger->getLogger();

        if (! $monolog instanceof MonologLogger) {
            throw new UnexpectedValueException(sprintf(
                'Log redaction tap expected an underlying %s instance, got %s.',
                MonologLogger::class,
                is_object($monolog) ? $monolog::class : get_debug_type($monolog),
            ));
        }

        $monolog->pushProcessor(new LogBullRedactionProcessor());
    }
}
