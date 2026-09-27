<?php

declare(strict_types=1);

namespace App\Domains\Exports\DTO;

final readonly class ExportCleanupResult
{
    /**
     * @param  list<string>  $messages
     */
    public function __construct(
        public int $processed,
        public int $failed,
        public array $messages = [],
    ) {}
}
