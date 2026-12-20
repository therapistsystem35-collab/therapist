<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Blog\Services\BlogSeoCache;
use App\Http\Seo\SitemapBuilder;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

final class SitemapController extends Controller
{
    public function __invoke(SitemapBuilder $builder): Response
    {
        $xml = Cache::remember('blog:sitemap'.BlogSeoCache::variant(), BlogSeoCache::TTL_SECONDS, fn (): string => $builder->build());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
