<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Core\Audit\Enums\AuditActorType;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;

/**
 * Input of the shared confirm step (spec 11.1). Direct confirm creates the request
 * ($existingRequestId null). The therapist's accept passes the locked pending
 * request's id.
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
        /** Null for submit (insert path). Set by the therapist's accept (update path). */
        public ?int $existingRequestId = null,
        /** The uuid the manage token was derived from. Generated here when absent. */
        public ?string $requestUuid = null,
        public string $locale = 'en',
        /** Direct confirm: how the patient proved the file, for the audit (booking_code, otp or portal). */
        public ?string $verificationMethod = null,
        /** Therapist accept: how the therapist chose to add the patient, for the audit. Auto when there was nothing to choose. */
        public ?BookingAcceptResolution $acceptResolution = null,
        /** Where the visit came from (v1.8). Null from the portal. */
        public ?string $src = null,
        /** HMAC of the visitor who sent a public link request. Null from the portal. */
        public ?string $visitorHash = null,
    ) {}
}
