<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Services;

use App\Domains\Subscriptions\Addons\Repositories\TherapistAddonRepository;

final class AddonAccessService
{
    public function __construct(
        private readonly TherapistAddonRepository $therapistAddonRepository,
    ) {}
}
