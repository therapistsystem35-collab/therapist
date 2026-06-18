<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Channels;

use App\Domains\Automation\DTO\SmsMessageData;

interface ISmsChannel
{
    public function send(SmsMessageData $data): void;
}
