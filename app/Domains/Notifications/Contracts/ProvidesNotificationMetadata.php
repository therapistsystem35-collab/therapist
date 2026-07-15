<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Contracts;

interface ProvidesNotificationMetadata
{
    /**
     * @return array<string, mixed>
     */
    public function getMetadata(): array;
}
