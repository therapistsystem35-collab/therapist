<?php

declare(strict_types=1);

namespace App\Core\Logging;

use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\FormattableHandlerInterface;

final class TapOpenAiPlainLogChannel
{
    public function __invoke(IlluminateLogger $logger): void
    {
        $formatter = new LineFormatter("%message%\n", null, true, true);

        foreach (TapRedactingLogChannel::monolog($logger)->getHandlers() as $handler) {
            if ($handler instanceof FormattableHandlerInterface) {
                $handler->setFormatter($formatter);
            }
        }
    }
}
