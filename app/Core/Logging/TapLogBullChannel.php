<?php

declare(strict_types=1);

namespace App\Core\Logging;

use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Handler\FilterHandler;
use Monolog\Level;

final class TapLogBullChannel
{
    public function __invoke(IlluminateLogger $logger): void
    {
        (new TapRedactingLogChannel())($logger);

        $monolog = TapRedactingLogChannel::monolog($logger);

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
