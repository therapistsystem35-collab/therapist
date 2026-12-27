<?php

declare(strict_types=1);

namespace App\Http\Data\Shared;

use App\Domains\Patients\Support\NationalityHelper;
use Spatie\LaravelData\Data;

/** One nationality of the nationality picker (NationalityHelper::options). */
final class NationalityData extends Data
{
    public function __construct(
        public string $iso,
        public string $name,
        public string $label,
        public string $flag,
        public bool $pinned,
    ) {}

    /** @return list<self> */
    public static function options(): array
    {
        return array_map(static fn (array $option): self => new self(...$option), NationalityHelper::options());
    }
}
