<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\PublicIntake\Submissions\Support\WaitingListVisibility;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;

final class HomeController extends Controller
{
    public function __invoke(
        SubscriptionPlanPreviewService $previewService,
        WaitingListVisibility $waitingListVisibility,
    ): View
    {
        return view('public.home', [
            'plansPreview' => $previewService->buildPreviewPayload(activeOnly: true),
            'showWaitingList' => $waitingListVisibility->isOpen(),
        ]);
    }
}
