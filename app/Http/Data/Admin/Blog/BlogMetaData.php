<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Optional;

/** Beside a blog category or author: whether Arabic is on, and (one category) whether it can be deleted. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BlogMetaData extends Data
{
    public function __construct(
        public bool $arabicEnabled,
        public bool|Optional $deleteBlocked = new Optional,
        public string|null|Optional $deleteMessage = new Optional,
    ) {}
}
