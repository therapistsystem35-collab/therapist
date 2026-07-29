<?php

declare(strict_types=1);

namespace App\Core\Logging;

use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Handler\FilterHandler;
use Monolog\Level;
use Monolog\Logger as MonologLogger;
use UnexpectedValueException;

final class TapLogBullChannel
{
    public function __invoke(IlluminateLogger $logger): void
    {
        $monolog = $logger->getLogger();

        if (! $monolog instanceof MonologLogger) {
            throw new UnexpectedValueException(sprintf(
                'LogBull tap expected an underlying %s instance, got %s.',
                MonologLogger::class,
                is_object($monolog) ? $monolog::class : get_debug_type($monolog),
            ));
        }

        $monolog->pushProcessor(new LogBullRedactionProcessor());

        $handlers = $monolog->getHandlers();
        $monolog->setHandlers(array_map(
            static fn ($handler): FilterHandler => new FilterHandler(
                $handler,
                [Level::Debug, Level::Warning, Level::Error],
            ),
            $handlers,
        ));
    }
}
