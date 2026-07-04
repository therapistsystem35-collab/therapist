<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use Illuminate\Support\Carbon;

interface ITherapistSubscriptionCancellationService
{
    public function cancelForTherapist(CancelTherapistSubscriptionData $data): Carbon;
}
