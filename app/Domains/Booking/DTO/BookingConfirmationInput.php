<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Core\Audit\Enums\AuditActorType;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;

/**
 * Input of the shared confirm step (spec 11.1). T6 uses it for direct confirm,
 * where the request does not exist yet ($existingRequestId null). T7's
 * therapist accept passes the locked pending request's id.
 */
final readonly class BookingConfirmationInput
{
    /**
     * @param  array<string, mixed>|null  $utm
     */
    public function __construct(
        public int $therapistId,
        public int $therapistLocationId,
        public string $date,
        public string $startTime,
        public BookingPatientType $patientType,
        public int $patientId,
        public int $durationMin,
        public string $phoneHash,
        public string $phoneE164,
        /** Hint only. Never changes the outcome. */
        public ?int $phoneOwnerUserId,
        public string $ipHash,
        public string $storedIdempotencyKey,
        public string $manageTokenHash,
        public bool $consent,
        public AuditActorType $actorType = AuditActorType::System,
        public ?int $actorUserId = null,
        public BookingRequestSource $source = BookingRequestSource::PublicLink,
        public ?array $utm = null,
        /** Null for submit (insert path). Set by T7 accept (update path, not built yet). */
        public ?int $existingRequestId = null,
        /** The uuid the manage token was derived from. Generated here when absent. */
        public ?string $requestUuid = null,
        /** Cleaned intake for the new request (insert path). */
        public ?array $intake = null,
        public string $locale = 'en',
    ) {}
}
