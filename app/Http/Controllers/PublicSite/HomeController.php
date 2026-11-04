<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Render\SitePage;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\PublicIntake\Submissions\Support\WaitingListVisibility;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Http\Resources\Site\Marketing\HomePageProps;
use App\Http\Resources\Site\Marketing\MarketingHomeCache;
use App\Http\Resources\Site\Marketing\MarketingSeo;
use App\Http\Resources\Site\SiteChromeResource;
use App\Support\Localization\PublicLocale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

final class HomeController extends Controller
{
    public function __invoke(
        Request $request,
        SubscriptionPlanPreviewService $previewService,
        WaitingListVisibility $waitingListVisibility,
        MarketingHomeCache $homeCache,
    ): Response {
        $locale = PublicLocale::normalize((string) $request->route('locale'));
        $page = HomePageProps::make($previewService->buildPreviewPayload(activeOnly: true), $waitingListVisibility->isOpen());

        $homeCache->sync($page);

        return SitePage::make(MarketingHomeCache::PAGE, [
            'chrome' => SiteChromeResource::forRequest($request, $locale, 'home'),
            'seo' => MarketingSeo::for($locale, 'home'),
            ...$page,
        ]);
    }

    /** The waiting-list phone field's country list, fetched when the dialog first opens. */
    public function phoneCountries(): JsonResponse
    {
        return response()
            ->json(['data' => PhoneCountryHelper::options()])
            ->header('Cache-Control', 'public, max-age=86400');
    }
}
