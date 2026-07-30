<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use App\Domains\Subscriptions\DTO\ExpiryNoticeData;
use App\Domains\Users\Models\User;

interface IExpiryNoticeService
{
    public function resolveForUser(User $user): ?ExpiryNoticeData;

    public function acknowledgePlanGracePopup(User $user): void;

    public function acknowledgeAiExpiryPopup(User $user): void;
}
