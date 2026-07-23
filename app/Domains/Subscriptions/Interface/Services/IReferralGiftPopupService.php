<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use App\Domains\Users\Models\User;

interface IReferralGiftPopupService
{
    public function shouldShowPopup(User $user): bool;

    public function acknowledgePopup(User $user): void;
}
