<?php

declare(strict_types=1);

namespace App\Http\Resources\Site\Marketing;

use App\Core\Render\SitePageCache;
use Illuminate\Contracts\Cache\Repository;

/**
 * The home page's rendered HTML depends on the public plans and the waiting-list switch.
 * SitePageCache keys a page by URL only, so the fingerprint of those props is stored here and a
 * change (a plan edit, a discount, the admin toggle) forgets the cached home before it renders.
 */
final class MarketingHomeCache
{
    public const string PAGE = 'marketing.home';

    private const string KEY = 'site:marketing.home:fingerprint';

    public function __construct(
        private readonly SitePageCache $pages,
        private readonly Repository $cache,
    ) {}

    /**
     * @param  array<string, mixed>  $props
     */
    public function sync(array $props): void
    {
        $fingerprint = sha1((string) json_encode($props, JSON_THROW_ON_ERROR));

        if ($this->cache->get(self::KEY) === $fingerprint) {
            return;
        }

        $this->pages->forget(self::PAGE);
        $this->cache->forever(self::KEY, $fingerprint);
    }
}
