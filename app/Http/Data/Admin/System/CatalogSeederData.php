<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\System;

use App\Core\Seeds\Enums\CatalogSeederKey;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A catalog seeder an admin can run, with its confirm copy. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CatalogSeederData extends Data
{
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $confirmTitle,
        public string $confirmBody,
        public string $buttonLabel,
    ) {}

    public static function forKey(CatalogSeederKey $key): self
    {
        return new self($key->value, $key->label(), $key->description(), $key->confirmTitle(), $key->confirmBody(), $key->buttonLabel());
    }
}
