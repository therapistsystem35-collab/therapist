<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Render\SitePage;
use App\Http\Resources\Site\Marketing\MarketingSeo;
use App\Http\Resources\Site\SiteChromeResource;
use App\Support\Localization\PublicLocale;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/** The marketing pages without page data of their own: About and Policies. */
final class MarketingPageController extends Controller
{
    public function about(Request $request): Response
    {
        return $this->page($request, 'about');
    }

    public function policies(Request $request): Response
    {
        return $this->page($request, 'policies');
    }

    /**
     * @param  'about'|'policies'  $page
     */
    private function page(Request $request, string $page): Response
    {
        $locale = PublicLocale::normalize((string) $request->route('locale'));

        return SitePage::make("marketing.{$page}", [
            'chrome' => SiteChromeResource::forRequest($request, $locale, $page),
            'seo' => MarketingSeo::for($locale, $page),
        ]);
    }
}
