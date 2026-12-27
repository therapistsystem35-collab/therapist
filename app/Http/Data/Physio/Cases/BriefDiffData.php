<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET …/brief/diff: what changed in the case since the brief was made, grouped by section. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BriefDiffData extends Data
{
    /**
     * @param  array<string, list<array<string, mixed>>>  $groups
     */
    public function __construct(
        public bool $hasSnapshot,
        /** Rows ({path, kind, before, after}) per group name; [] when there is nothing. */
        public array $groups,
    ) {}

    /**
     * @param  array<string, list<array<string, mixed>>>  $groups
     */
    public static function forGroups(bool $hasSnapshot, array $groups): self
    {
        return new self($hasSnapshot, $groups);
    }

    public static function none(): self
    {
        return self::forGroups(false, []);
    }
}
