<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/** One open online booking request on the therapist's sheet (BookingRequestSheetService::rows). */
final class BookingRequestRowData extends Data
{
    public function __construct(
        public string $id,
        /** Equals `request_key` of the calendar entry. */
        public string $key,
        public string $name,
        public bool $returning,
        public string $typeLabel,
        public string $dateLabel,
        public string $timeLabel,
        public int $duration,
        public string $durationLabel,
        public string $locationName,
        public bool $locationDeleted,
        public string $phone,
        public ?string $whatsAppUrl,
        public ?string $callUrl,
        public int $sameTime,
        public ?string $sameTimeText,
        public bool $blocked,
        public ?string $blockedText,
        public int $strikes,
        public string $strikesLabel,
        public string $timeLeft,
        public bool $expiresSoon,
        /** slot or location */
        public ?string $conflict,
        public ?string $conflictText,
        public bool $canAccept,
        /** Accept is shown disabled with `acceptBlockedText` (the time asked for was taken while a proposal was open). */
        public ?string $acceptBlockedReason,
        public ?string $acceptBlockedText,
        /** "Edit time" is offered: a new patient, while proposal messages are left. */
        public bool $canPropose,
        public int $proposalsSent,
        public int $proposalsMax,
        public bool $proposalLimitReached,
        public ?string $proposalLimitText,
        /** A time was proposed and the patient has not answered yet; `dateLabel`/`timeLabel` stay the time asked for. */
        public ?BookingProposalData $proposal,
        public ?string $ownerPatientName,
        public ?string $ownerFileNo,
        public bool $ownerHasAccount,
        public bool $needsChoice,
        /** One-click accept works, and the dialog offers another way (add as a dependent). */
        public bool $canChoose,
        /** Who the patient said the booking is for, when it is not for themself. */
        public ?string $forText,
        public BookingEditDetailsData $editDetails,
        public ?string $limitWarning,
        public bool $unresolvable,
        public bool $removedFile,
        public BookingAcceptDialogData $accept,
        /** Whether a reject or accept sends the patient a WhatsApp, so the dialog can say so truthfully. */
        public bool $messagesPatient,
    ) {}
}
