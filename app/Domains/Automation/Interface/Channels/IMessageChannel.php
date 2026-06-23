<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Channels;

use App\Domains\Automation\DTO\MessageData;

interface IMessageChannel
{
    public function send(MessageData $data): void;
}
