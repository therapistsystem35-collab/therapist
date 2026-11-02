<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IBookingBlockRepository;
use App\Domains\Booking\Models\BookingBlock;
use Illuminate\Support\Collection;

final class BookingBlockRepository implements IBookingBlockRepository
{
    public function upcoming(int $therapistUserId, string $today): Collection
    {
        return BookingBlock::query()
            ->where('therapist_id', $therapistUserId)
            ->whereDate('end_date', '>=', $today)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

    public function create(array $attributes): BookingBlock
    {
        return BookingBlock::query()->create($attributes);
    }

    public function findForTherapist(int $therapistUserId, int $blockId): ?BookingBlock
    {
        return BookingBlock::query()
            ->where('therapist_id', $therapistUserId)
            ->whereKey($blockId)
            ->first();
    }

    public function delete(BookingBlock $block): void
    {
        $block->delete();
    }
}
