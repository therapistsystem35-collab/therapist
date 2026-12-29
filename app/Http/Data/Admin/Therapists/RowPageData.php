<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use Spatie\LaravelData\Data;

/**
 * A numbered page of rows built by a domain formatter (subscription history, validity days, quota limits):
 * their shapes are the formatters' and the SPA types them.
 */
final class RowPageData extends Data
{
    /**
     * @param  list<array<string, mixed>>  $data
     * @param  array{total: int, per_page: int, current_page: int, last_page: int}  $meta
     */
    public function __construct(
        public array $data,
        public array $meta,
    ) {}
}
