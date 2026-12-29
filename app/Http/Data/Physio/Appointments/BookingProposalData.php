<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/**
 * A time proposed to the patient, waiting for the answer. `dispatchAt` (null once sent), `sentAt` and
 * `expiresAt` are ISO 8601; `sent` means the patient holds this very time.
 */
final class BookingProposalData extends Data
{
    public function __construct(
        public string $timeLabel,
        public string $expiresLabel,
        public bool $sent,
        public ?string $dispatchAt,
        public ?string $sentAt,
        public ?string $expiresAt,
        public ?string $sentTimeLabel,
        public bool $canSendNow,
        public bool $canCancel,
        public ?string $whatsAppUrl,
        public string $manageUrl,
    ) {}
}
