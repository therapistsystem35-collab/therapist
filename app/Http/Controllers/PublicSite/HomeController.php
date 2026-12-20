<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Render\SitePage;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Http\Resources\Site\Marketing\HomePageProps;
use App\Http\Resources\Site\Marketing\MarketingHomeCache;
use App\Http\Resources\Site\Marketing\MarketingSeo;
use App\Http\Resources\Site\SiteChromeResource;
use App\Support\Localization\PublicLocale;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

final class HomeController extends Controller
{
    public function __invoke(
        Request $request,
        SubscriptionPlanPreviewService $previewService,
        MarketingHomeCache $homeCache,
    ): Response {
        $locale = PublicLocale::normalize((string) $request->route('locale'));
        $page = HomePageProps::make($previewService->buildPreviewPayload(activeOnly: true));

        $homeCache->sync($page);

        return SitePage::make(MarketingHomeCache::PAGE, [
            'chrome' => SiteChromeResource::forRequest($request, $locale, 'home'),
            'seo' => MarketingSeo::for($locale, 'home'),
            ...$page,
        ]);
    }
}
