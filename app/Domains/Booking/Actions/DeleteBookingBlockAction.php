<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Interface\IBookingBlockRepository;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use App\Domains\Booking\Support\WritesBookingAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteBookingBlockAction
{
    use ResolvesBookingTherapist;
    use WritesBookingAudit;

    public function __construct(
        private readonly IBookingBlockRepository $blocks,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(mixed $blockId): void
    {
        $therapist = $this->therapist();
        $id = is_int($blockId) || (is_string($blockId) && ctype_digit($blockId)) ? (int) $blockId : 0;

        $block = $id > 0 ? $this->blocks->findForTherapist($therapist->id, $id) : null;

        if ($block === null) {
            throw ValidationException::withMessages([
                'block' => 'That block no longer exists. Refresh the page to see your current blocks.',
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

            $this->audit($this->audit, 'booking_block.deleted', $therapist, 'booking_block', $blockId, $old, []);
        });
    }
}
