<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Actions;

use App\Domains\Subscriptions\DTO\CancelTherapistSubscriptionData;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionCancellationService;
use Illuminate\Support\Carbon;

final class CancelTherapistSubscriptionAction
{
    public function __construct(
        private readonly ITherapistSubscriptionCancellationService $cancellationService,
    ) {}

    public function execute(CancelTherapistSubscriptionData $data): Carbon
    {
        return $this->cancellationService->cancelForTherapist($data);
    }
}
