<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Dashboard;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An admin or therapist connected now; patients are never listed. */
#[MapName(SnakeCaseMapper::class)]
final class OnlineAccountData extends Data
{
    public function __construct(
        public string $name,
        public string $role,
        public bool $isYou,
    ) {}
}
