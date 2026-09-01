<?php

declare(strict_types=1);

namespace App\Core\Logging;

use LogBull\Handlers\LaravelHandler;
use Monolog\Handler\NullHandler;
use Monolog\Logger as MonologLogger;

/**
 * LogBull custom-channel factory.
 *
 * LaravelHandler throws when project_id/host are blank, and LogManager then
 * silently swaps in the emergency file logger — skipping channel taps, so
 * redaction and level filters never attach. A NullHandler Monolog instance
 * keeps the tap pipeline intact when LogBull is not configured (CI, local).
 */
final class MakeLogBullLogger
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __invoke(array $config): MonologLogger
    {
        $projectId = trim((string) ($config['project_id'] ?? ''));
        $host = trim((string) ($config['host'] ?? ''));

        if ($projectId !== '' && $host !== '') {
            return (new LaravelHandler())($config);
        }

        $logger = new MonologLogger('logbull');
        $logger->pushHandler(new NullHandler());

        return $logger;
    }
}
