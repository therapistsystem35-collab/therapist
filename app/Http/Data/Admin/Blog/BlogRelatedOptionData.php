<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use Spatie\LaravelData\Data;

/**
 * A post that can be linked as related. `url` (its English address) and `urls` (its address read in each language,
 * the fallback included) only for a published post, which has a public address.
 */
final class BlogRelatedOptionData extends Data
{
    /**
     * @param  array<string, string>  $urls  by locale (en, ar, fr)
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $url,
        public array $urls = [],
    ) {}
}
