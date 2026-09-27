<?php

declare(strict_types=1);

namespace App\Domains\Storage\DTO;

final readonly class StorageReconcileResult
{
    /**
     * @param  list<string>  $messages
     */
    public function __construct(
        public int $fixed,
        public int $skipped,
        public array $messages = [],
    ) {}
}
