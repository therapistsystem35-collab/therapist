<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Repositories\BookingBlockRepository;
use App\Domains\Booking\Support\BookingInt;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use App\Domains\Booking\Support\WritesBookingAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteBookingBlockAction
{
    use ResolvesBookingTherapist;
    use WritesBookingAudit;

    public function __construct(
        private readonly BookingBlockRepository $blocks,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(mixed $blockId): void
    {
        $therapist = $this->therapist();
        $id = BookingInt::parse($blockId) ?? 0;

        $block = $id > 0 ? $this->blocks->findForTherapist($therapist->id, $id) : null;

        if ($block === null) {
            throw ValidationException::withMessages([
                'block' => __('booking.settings.errors.block_gone'),
            ]);
        }

        DB::transaction(function () use ($therapist, $block): void {
            $old = [
                'start_date' => $block->start_date->toDateString(),
                'end_date' => $block->end_date->toDateString(),
                'start_time' => $block->start_time !== null ? substr((string) $block->start_time, 0, 5) : null,
                'end_time' => $block->end_time !== null ? substr((string) $block->end_time, 0, 5) : null,
                'therapist_location_id' => $block->therapist_location_id,
                'label' => $block->label,
            ];
            $blockId = $block->id;

            $this->blocks->delete($block);

            $this->audit($this->audit, AuditAction::BookingBlockDeleted, $therapist, 'booking_block', $blockId, $old, []);
        });
    }
}
