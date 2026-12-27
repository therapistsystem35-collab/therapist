<?php

declare(strict_types=1);

namespace App\Http\Data\Shared;

use App\Domains\Patients\Support\PhoneCountryHelper;
use Spatie\LaravelData\Data;

/** One country of a phone input's picker (PhoneCountryHelper::options). */
final class PhoneCountryData extends Data
{
    public function __construct(
        public string $iso,
        public string $name,
        public string $dial,
        public string $label,
        public string $example,
        public string $flag,
    ) {}

    /** @return list<self> */
    public static function options(): array
    {
        return array_map(static fn (array $option): self => new self(...$option), PhoneCountryHelper::options());
    }
}
