<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Enums;

interface NotificationType
{
    public function value(): string;

    public function label(): string;

    public function isSystemAlert(): bool;
}
