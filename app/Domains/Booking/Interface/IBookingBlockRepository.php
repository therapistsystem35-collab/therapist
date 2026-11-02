<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Booking\Models\BookingBlock;
use Illuminate\Support\Collection;

interface IBookingBlockRepository
{
    /**
     * Blocks that have not fully passed (`end_date >= $today`), soonest first.
     * Past blocks stay in the table and are simply not listed (spec 5.2.6).
     *
     * @return Collection<int, BookingBlock>
     */
    public function upcoming(int $therapistUserId, string $today): Collection;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): BookingBlock;

    public function findForTherapist(int $therapistUserId, int $blockId): ?BookingBlock;

    public function delete(BookingBlock $block): void;
}
