<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Repositories\BookingBlockRepository;
use App\Domains\Booking\Services\BookingBlockValidator;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use App\Domains\Booking\Support\WritesBookingAudit;
use Illuminate\Support\Facades\DB;

/**
 * Creates a block. Never touches appointments or booking requests (spec 5.4.3,
 * 5.4.4): the impact preview only warns about them.
 */
final class CreateBookingBlockAction
{
    use ResolvesBookingTherapist;
    use WritesBookingAudit;

    public function __construct(
        private readonly BookingBlockRepository $blocks,
        private readonly BookingBlockValidator $validator,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(CreateBookingBlockData $data): BookingBlock
    {
        $therapist = $this->therapist();
        $attributes = $this->validator->normalise($therapist, $data);

        return DB::transaction(function () use ($therapist, $attributes): BookingBlock {
            $block = $this->blocks->create(array_merge($attributes, ['therapist_id' => $therapist->id]));

            $this->audit(
                $this->audit,
                AuditAction::BookingBlockCreated,
                $therapist,
                'booking_block',
                $block->id,
                [],
                $attributes,
            );

            return $block;
        });
    }
}
