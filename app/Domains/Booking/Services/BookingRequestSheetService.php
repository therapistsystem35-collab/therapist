<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Appointments\Support\LevantineArabicDate;
use App\Domains\Automation\Support\WhatsAppVariableSanitizer;
use App\Domains\Booking\DTO\BookingAcceptOptions;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Booking\Support\BookingMessageText;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Read model of the pending sheet (spec 10): the live pending requests of one therapist, soonest
 * slot first, each with what the therapist needs to decide and the WhatsApp and Call links to reach
 * the patient. Conflicts are computed live with the availability engine and never stored (spec 10.5).
 * Several pending requests may ask for the same time (decision 1): each row says so.
 */
final class BookingRequestSheetService
{
    public const string CONFLICT_SLOT = 'slot';

    public const string CONFLICT_LOCATION = 'location';

    public function __construct(
        private readonly IAvailabilityService $availability,
        private readonly LocationSettingsRepository $locations,
        private readonly IStrikeRepository $strikes,
        private readonly PhoneDisplayFormatter $phoneFormatter,
        private readonly BookingPatientResolver $patients,
        private readonly WhatsAppVariableSanitizer $sanitizer,
        private readonly BlockedPhoneRepository $blockedPhones,
        private readonly BookingSettingsRepository $settings,
        private readonly IBookingRequestRepository $requests,
        private readonly AppointmentClock $clock,
        private readonly BookingExpiryWatchdog $watchdog,
        private readonly BookingTokenService $tokens,
    ) {}

    /**
     * Pending requests that can still be answered, soonest slot first and, for the same slot, the one that
     * runs out first. One past `expires_at` is waiting for the expiry job and is not shown, because it cannot
     * be accepted any more. One with a proposed time is listed too, as waiting for the patient, and is sorted
     * by the time it holds.
     *
     * @return Collection<int, BookingRequest>
     */
    public function pendingRequests(int $therapistId): Collection
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->open()
            ->where('expires_at', '>', CarbonImmutable::now()->setTimezone((string) config('app.timezone')))
            ->with(['patient.user', 'therapistLocation', 'therapist.therapistProfile'])
            ->orderBy('date')
            ->orderBy('start_time')
            ->orderBy('expires_at')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (BookingRequest $request): string => $request->heldDate().' '.$request->heldTime())
            ->values();
    }

    /**
     * The ids of the requests the sheet would list, for the poll: when they change (one arrived, one was
     * answered or ran out, even both at once so the count stays the same) the calendar fetches again.
     *
     * @return list<int>
     */
    public function pendingIds(int $therapistId): array
    {
        $this->watchdog->check();

        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->open()
            ->where('expires_at', '>', CarbonImmutable::now()->setTimezone((string) config('app.timezone')))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(int $therapistId): array
    {
        $now = CarbonImmutable::now();
        $pending = $this->pendingRequests($therapistId);

        return $pending
            ->map(fn (BookingRequest $request): array => $this->row($request, $now, $this->sameTimeCount($request, $pending)))
            ->values()
            ->all();
    }

    /**
     * Online bookings confirmed in the last seven days, newest first, whether the therapist accepted them
     * (new patient) or the system did (returning patient). The day and time are the appointment's own, so a
     * later move is shown; a cancelled or deleted appointment drops out.
     *
     * @return list<array<string, mixed>>
     */
    public function recentlyBooked(int $therapistId): array
    {
        $arabic = app()->getLocale() === 'ar';

        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->where('status', BookingRequestStatus::Accepted)
            ->where('decided_at', '>=', CarbonImmutable::now()->subDays(max(1, (int) config('booking.recently_booked_days', 7)))->setTimezone((string) config('app.timezone')))
            ->whereHas('appointmentSchedule', fn ($query) => $query->where('status', '!=', AppointmentStatus::Cancelled))
            ->with(['appointmentSchedule.patient.user', 'appointmentSchedule.therapistLocation'])
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->limit(max(1, (int) config('booking.recently_booked_limit', 10)))
            ->get()
            ->map(function (BookingRequest $request) use ($arabic): array {
                $appointment = $request->appointmentSchedule;
                $start = CarbonImmutable::parse($appointment->date->toDateString().' '.$appointment->time);
                $name = trim((string) $appointment->patient?->fullName());
                $returning = $request->patient_type === BookingPatientType::Returning;

                return [
                    'name' => $name !== '' ? $name : __('booking.physio_calendar.request_patient'),
                    'returning' => $returning,
                    'typeLabel' => $returning ? __('booking.sheet.type_returning') : __('booking.sheet.type_new'),
                    'dateLabel' => $arabic ? BookingPatientDate::day($start, 'ar') : $start->format('D, M j'),
                    'timeLabel' => $arabic ? LevantineArabicDate::time($start) : $start->format('g:i A'),
                    'locationName' => (string) ($appointment->therapistLocation?->name ?? ''),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Other pending requests at the same location whose times overlap this one (spec 10.4).
     *
     * @param  Collection<int, BookingRequest>  $pending
     */
    private function sameTimeCount(BookingRequest $request, Collection $pending): int
    {
        [$start, $end] = $this->minutes($request);

        return $pending->filter(function (BookingRequest $other) use ($request, $start, $end): bool {
            if ($other->id === $request->id
                || $other->therapist_location_id !== $request->therapist_location_id
                || $other->heldDate() !== $request->heldDate()) {
                return false;
            }

            [$otherStart, $otherEnd] = $this->minutes($other);

            return $otherStart < $end && $start < $otherEnd;
        })->count();
    }

    /**
     * @return array{0: int, 1: int} start and end, in minutes from midnight
     */
    private function minutes(BookingRequest $request): array
    {
        [$hours, $minutes] = array_map('intval', explode(':', $request->heldTime()));
        $start = $hours * 60 + $minutes;

        return [$start, $start + (int) $request->duration_min];
    }

    /**
     * Why the slot cannot be accepted right now, or null (spec 10.5). The same re-check the accept runs,
     * with the length snapshotted on the request and its exact start, so a row is never flagged only
     * because a setting changed since the patient asked (session length, start spacing, horizon), and
     * never left open when the accept would refuse it (capacity, hours, buffer, blocks, daily cap).
     */
    public function conflictFor(BookingRequest $request): ?string
    {
        $therapistId = (int) $request->therapist_id;
        $location = $request->therapist_location_id !== null
            ? $this->locations->findOwnedLocation($therapistId, (int) $request->therapist_location_id)
            : null;
        $offered = $location !== null && ($this->locations->settingsByLocation($therapistId)->get($location->id)?->offered ?? false);

        if (! $offered) {
            return self::CONFLICT_LOCATION;
        }

        $fits = $this->availability->isSlotAvailable(new SlotQueryData(
            $therapistId,
            (int) $request->therapist_location_id,
            $request->date->toDateString(),
            $request->patient_type,
            excludeBookingRequestId: (int) $request->id,
            isRecheck: true,
            durationMin: (int) $request->duration_min,
        ), substr((string) $request->start_time, 0, 5));

        return $fits ? null : self::CONFLICT_SLOT;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(BookingRequest $request, CarbonImmutable $now, int $sameTime): array
    {
        $waiting = $request->status === BookingRequestStatus::TimeProposed;
        // While a proposal waits, the time asked for is released: nothing to flag on it.
        $conflict = $waiting ? null : $this->conflictFor($request);
        $blocked = $this->blockedPhones->isBlocked((int) $request->therapist_id, (string) $request->phone_hash);
        $start = CarbonImmutable::parse($request->date->toDateString().' '.substr((string) $request->start_time, 0, 5));
        $patient = $request->patient;
        $name = $patient !== null ? trim((string) $patient->user?->fullName()) : trim((string) $request->full_name);
        $returning = $request->patient_type === BookingPatientType::Returning;
        // The therapist reads the sheet in the panel language. Arabic dates follow the WhatsApp messages.
        $arabic = BookingMessageText::normalizeLocale(app()->getLocale()) === 'ar';
        $strikes = $this->strikes->countFor((int) $request->therapist_id, (string) $request->phone_hash);

        // From the phone's owner as it is now, never the one stored at submit: an account made since then
        // still gets its choice (spec 11.1 step 4.2). The accept works the options out again under the lock.
        // Privacy: a name is only ever a file of THIS therapist (spec 15.4 item 10). An account without a
        // file here, or with files only at other therapists, is just "has an account".
        $options = $this->patients->options($request);
        $files = array_slice($options->files, 0, (int) config('booking.sheet_owner_names_shown'));
        $fileNames = array_values(array_filter(array_column($files, 'name'), fn (string $n): bool => $n !== ''));
        // A new patient request on a phone that already has a file here: the patient was told nothing,
        // so the file number is how the therapist spots it.
        $fileNumbers = $request->patient_id === null
            ? array_values(array_filter(array_column($files, 'fileNo'), fn (string $n): bool => $n !== ''))
            : [];

        $proposalsMax = (int) config('booking.max_proposals_per_request');
        $limitReached = (int) $request->proposals_sent >= $proposalsMax;
        $expires = CarbonImmutable::instance($request->expires_at);
        $minutesLeft = max(0, (int) $now->diffInMinutes($expires, false));

        return [
            'id' => (int) $request->id,
            'key' => $request->cardKey(),
            'name' => $name !== '' ? $name : __('booking.physio_calendar.request_patient'),
            'returning' => $returning,
            'typeLabel' => $returning ? __('booking.sheet.type_returning') : __('booking.sheet.type_new'),
            'dateLabel' => $arabic ? BookingPatientDate::day($start, 'ar') : $start->format('D, M j'),
            'timeLabel' => $arabic ? LevantineArabicDate::time($start) : $start->format('g:i A'),
            'duration' => (int) $request->duration_min,
            'durationLabel' => __('booking.sheet.length_value', ['count' => (int) $request->duration_min]),
            'locationName' => (string) ($request->therapistLocation?->name ?? ''),
            'locationDeleted' => $request->therapistLocation?->trashed() ?? true,
            'phone' => $this->phoneFormatter->format((string) $request->phone_e164),
            'whatsAppUrl' => BookingContactLinks::whatsApp($request->phone_e164, $this->prefill($request, $name)),
            'callUrl' => BookingContactLinks::tel($request->phone_e164),
            'sameTime' => $sameTime,
            'sameTimeText' => $sameTime > 0 ? trans_choice('booking.sheet.same_time', $sameTime, ['count' => $sameTime]) : null,
            'blocked' => $blocked,
            'blockedText' => $blocked ? __('booking.sheet.blocked_text') : null,
            'strikes' => $strikes,
            'strikesLabel' => $strikes > 0 ? trans_choice('booking.sheet.strikes_count', $strikes, ['count' => $strikes]) : __('booking.sheet.strikes_none'),
            'timeLeft' => $minutesLeft >= 60
                ? __('booking.sheet.time_left_hours', ['hours' => intdiv($minutesLeft, 60), 'minutes' => $minutesLeft % 60])
                : __('booking.sheet.time_left_minutes', ['minutes' => $minutesLeft]),
            'expiresSoon' => $minutesLeft < (int) config('booking.sheet_expires_soon_minutes'),
            'conflict' => $conflict,
            'conflictText' => match ($conflict) {
                self::CONFLICT_LOCATION => __('booking.sheet.conflict_location'),
                self::CONFLICT_SLOT => __('booking.sheet.conflict_slot'),
                default => null,
            },
            'canAccept' => ! $waiting && $conflict === null && ! $blocked && ! $request->original_slot_lost,
            // Why a waiting request cannot be accepted although it is pending: its own time was taken while a proposal was open.
            'acceptBlockedReason' => ! $waiting && ! $blocked && $request->original_slot_lost ? 'original_slot_lost' : null,
            'acceptBlockedText' => ! $waiting && ! $blocked && $request->original_slot_lost ? __('booking.sheet.error_original_lost') : null,
            // New patients only, only when the accept needs no file choice, and only while proposal messages are left.
            'canPropose' => ! $returning && ! $blocked && ! $limitReached
                && in_array(BookingAcceptResolution::Auto, $options->choices, true),
            'proposalsSent' => (int) $request->proposals_sent,
            'proposalsMax' => $proposalsMax,
            'proposalLimitReached' => $limitReached,
            'proposalLimitText' => $limitReached && ! $returning ? __('booking.proposal.limit_reached') : null,
            'proposal' => $waiting ? $this->proposal($request, $name, $arabic) : null,
            // Only ever this therapist's own patients' names: the owner's own file, or a dependent's the
            // phone reaches. Null when the phone reaches no file here.
            'ownerPatientName' => $fileNames !== [] ? implode(', ', $fileNames) : null,
            'ownerFileNo' => $fileNumbers !== [] ? implode(', ', $fileNumbers) : null,
            'ownerHasAccount' => $options->phoneHasOwner,
            // Anything but a plain new patient or a reachable returning file opens the dialog (spec 11.1 step 4).
            'needsChoice' => ! in_array($options->situation, [BookingAcceptOptions::READY, BookingAcceptOptions::INVALID_PHONE], true),
            // "Me" bookings accept in one click; this opens the dialog to add the patient as a dependent instead.
            'canChoose' => $options->situation === BookingAcceptOptions::READY && count($options->choices) > 1,
            'forText' => $request->booking_for !== null && $request->booking_for !== BookingForWhom::Me
                ? __('booking.sheet.for_whom', ['who' => $request->booking_for->label(), 'booker' => (string) $request->booker_name])
                : null,
            'editDetails' => $this->editDetails($request, $options),
            'limitWarning' => $this->limitWarning($request),
            'unresolvable' => $options->unresolvable && $options->situation !== BookingAcceptOptions::REMOVED_FILE,
            'removedFile' => $options->situation === BookingAcceptOptions::REMOVED_FILE,
            'accept' => $this->acceptDialog($request, $options),
            // Whether a reject or accept sends the patient a WhatsApp, so the dialog can say so truthfully.
            'messagesPatient' => BookingPatientMessages::enabled(),
        ];
    }

    /**
     * The edit form of an open request. `fullName` and `bookingFor` are null for a returning patient, whose
     * name is on the patient record; `date` and `time` are null while a proposed time waits for the patient,
     * and the relationship is then the only option. With an account on the number there is no guardian name
     * to type: `guardianNote` says why.
     *
     * @return array<string, mixed>
     */
    private function editDetails(BookingRequest $request, BookingAcceptOptions $options): array
    {
        $names = $request->patient_type === BookingPatientType::New;
        $waiting = $request->status === BookingRequestStatus::TimeProposed;
        $current = $request->booking_for ?? BookingForWhom::Me;

        return [
            'fullName' => $names ? trim((string) $request->full_name) : null,
            'bookingFor' => $names ? $current->value : null,
            'options' => ! $names ? [] : array_map(
                static fn (BookingForWhom $for): array => ['value' => $for->value, 'label' => __('booking.edit_details.for.'.$for->value)],
                array_values(array_filter(BookingForWhom::cases(), static fn (BookingForWhom $for): bool => $waiting
                    ? $for === $current
                    : $for !== BookingForWhom::Me || ! $request->isForSomeoneElse())),
            ),
            'date' => $waiting ? null : $request->date->toDateString(),
            'time' => $waiting ? null : substr((string) $request->start_time, 0, 5),
            'guardianName' => ! $names || $options->phoneHasOwner ? null : trim((string) $request->booker_name),
            'guardianNote' => match (true) {
                ! $names, ! $options->phoneHasOwner => null,
                $options->situation === BookingAcceptOptions::STAFF_ACCOUNT => __('booking.edit_details.guardian_staff'),
                default => __('booking.edit_details.guardian_account'),
            },
        ];
    }

    /**
     * The time offered to the patient, until when, and a link to send it by hand (a patient the message did
     * not reach, or one without WhatsApp messages from TheraLink).
     *
     * `dispatchAt` is when the message goes (null once sent), `sentAt` when the patient got it, `expiresAt` when the
     * patient's answer window closes; all ISO 8601. `sent` means the patient holds this very time.
     *
     * @return array<string, mixed>
     */
    private function proposal(BookingRequest $request, string $name, bool $arabic): array
    {
        $start = CarbonImmutable::parse($request->heldDate().' '.$request->heldTime());
        $expires = CarbonImmutable::instance($request->expires_at)->setTimezone($this->clock->practiceZone((int) $request->therapist_id));
        $label = static fn (CarbonImmutable $at): string => $arabic
            ? BookingPatientDate::day($at, 'ar').' · '.LevantineArabicDate::time($at)
            : $at->format('D, M j').' · '.$at->format('g:i A');
        $url = route('booking.manage.show', ['token' => $this->tokens->forRequest((string) $request->uuid)]);

        return [
            'timeLabel' => $label($start),
            'expiresLabel' => $label($expires),
            'sent' => $request->proposal_dispatch_at === null && $request->proposal_sent_at !== null,
            'dispatchAt' => $request->proposal_dispatch_at?->toIso8601String(),
            'sentAt' => $request->proposal_sent_at?->toIso8601String(),
            'expiresAt' => $request->expires_at?->toIso8601String(),
            'sentTimeLabel' => $request->sent_proposed_date !== null
                ? $label(CarbonImmutable::parse($request->sent_proposed_date->toDateString().' '.substr((string) $request->sent_proposed_start_time, 0, 5)))
                : null,
            'canSendNow' => $request->proposal_dispatch_at !== null,
            'canCancel' => true,
            'whatsAppUrl' => BookingContactLinks::whatsApp($request->phone_e164, $this->proposalPrefill($request, $name, $url)),
            'manageUrl' => $url,
        ];
    }

    private function proposalPrefill(BookingRequest $request, string $name, string $url): string
    {
        $locale = BookingMessageText::normalizeLocale($request->locale);
        $when = static function (string $date, string $time) use ($locale): string {
            $day = CarbonImmutable::parse($date);

            return BookingPatientDate::day($day, $locale).' '.BookingPatientDate::time($time, $locale);
        };

        return __('booking.prefill.proposal', [
            ...$this->sanitizer->sanitize([
                'name' => (string) (preg_split('/\s+/u', $name, 2, PREG_SPLIT_NO_EMPTY)[0] ?? ''),
                'therapist' => $request->therapist !== null ? BookingTherapistName::forLocale($request->therapist, $locale) : '',
                'new' => $when($request->heldDate(), $request->heldTime()),
                'old' => $when($request->date->toDateString(), substr((string) $request->start_time, 0, 5)),
            ], ['name' => '', 'therapist' => '', 'new' => '', 'old' => '']),
            'url' => $url,
        ], $locale);
    }

    /**
     * What the accept dialog shows for one row: the lead line and the choices, none of them picked
     * (spec 11.1 step 4). `value` is what the sheet sends back; the accept checks it again under the lock.
     *
     * @return array{situation: string, lead: string, choices: list<array{value: string, label: string, hint: string, needsName: bool, needsRelationship: bool}>, name: string}
     */
    private function acceptDialog(BookingRequest $request, BookingAcceptOptions $options): array
    {
        $removed = $options->removedFile;
        $removedName = $removed !== null ? ($removed['name'] !== '' ? $removed['name'] : $removed['fileNo']) : '';
        $ownFile = collect($options->files)->firstWhere('own', true);
        // The owner is named as guardian only when they are this therapist's patient themselves.
        $guardian = $options->ownerIsPatientHere && $ownFile !== null && $ownFile['name'] !== ''
            ? $ownFile['name']
            : __('booking.accept.guardian_account');
        $choices = [];

        foreach ($options->choices as $resolution) {
            if ($resolution === BookingAcceptResolution::BookFile) {
                foreach ($options->files as $file) {
                    $choices[] = $this->choice($resolution->value.':'.$file['id'], __('booking.accept.choice_book_file', [
                        'name' => $file['name'] !== '' ? $file['name'] : $file['fileNo'],
                        'file' => $file['fileNo'],
                    ]), __('booking.accept.choice_book_file_hint'));
                }

                continue;
            }

            $choice = match ($resolution) {
                BookingAcceptResolution::Auto => $this->choice($resolution->value, __('booking.accept.choice_auto'), __('booking.accept.choice_auto_hint'), needsName: $request->patient_id === null),
                BookingAcceptResolution::LinkExisting => $this->choice($resolution->value, __('booking.accept.choice_link_existing'), __('booking.accept.choice_link_existing_hint')),
                BookingAcceptResolution::CreateDependent => $this->choice($resolution->value, __('booking.accept.choice_create_dependent'), __('booking.accept.choice_create_dependent_hint', ['guardian' => $options->phoneHasOwner ? $guardian : ((string) $request->booker_name !== '' ? (string) $request->booker_name : __('booking.accept.guardian_booker'))]), needsName: true, needsRelationship: true, needsGuardianName: ! $options->phoneHasOwner),
                BookingAcceptResolution::RestoreFile => $this->choice($resolution->value, __('booking.accept.choice_restore_file'), __('booking.accept.choice_restore_file_hint', ['name' => $removedName])),
                BookingAcceptResolution::CreateNew => $this->choice($resolution->value, __('booking.accept.choice_create_new'), match (true) {
                    $removed !== null => __('booking.accept.choice_create_new_removed_hint', ['name' => $removedName]),
                    $options->phoneHasOwner => __('booking.accept.choice_create_new_no_phone_hint'),
                    $options->situation === BookingAcceptOptions::STAFF_ACCOUNT => __('booking.accept.choice_create_new_no_phone_hint'),
                    default => __('booking.accept.choice_create_new_phone_hint'),
                }, needsName: $options->createNewNeedsName),
                default => null,
            };

            if ($choice !== null) {
                $choices[] = $choice;
            }
        }

        $files = implode(', ', array_values(array_filter(array_column($options->files, 'name'), fn (string $n): bool => $n !== '')));

        return [
            'situation' => $options->situation,
            'lead' => match ($options->situation) {
                BookingAcceptOptions::FILES => __('booking.accept.lead_files', ['names' => $files]),
                BookingAcceptOptions::ACCOUNT => __('booking.accept.lead_account'),
                BookingAcceptOptions::REMOVED_FILE => __('booking.accept.lead_removed', ['name' => $removedName, 'file' => (string) ($removed['fileNo'] ?? '')]),
                BookingAcceptOptions::STAFF_ACCOUNT => __('booking.accept.lead_staff'),
                BookingAcceptOptions::NEW_FILE_ONLY => __('booking.accept.lead_new_file_only'),
                default => __('booking.accept.error_choose'),
            },
            'choices' => $choices,
            // The requester's typed name, offered for a person this accept creates. A returning request has none.
            'name' => trim((string) $request->full_name),
            'guardianName' => trim((string) $request->booker_name),
            'relationships' => array_map(
                static fn (string $value): array => ['value' => $value, 'label' => __('booking.relationships.'.str_replace(' ', '_', $value))],
                BookingPatientResolver::RELATIONSHIPS,
            ),
        ];
    }

    /**
     * One choice of the accept dialog: a short heading and the plain one line under it (spec 11.1 step 4).
     *
     * @return array{value: string, label: string, hint: string, needsName: bool, needsRelationship: bool}
     */
    private function choice(string $value, string $label, string $hint, bool $needsName = false, bool $needsRelationship = false, bool $needsGuardianName = false): array
    {
        return ['value' => $value, 'label' => $label, 'hint' => $hint, 'needsName' => $needsName, 'needsRelationship' => $needsRelationship, 'needsGuardianName' => $needsGuardianName];
    }

    /**
     * Accepting above the patient's booking limit is allowed, so the therapist is only warned.
     */
    private function limitWarning(BookingRequest $request): ?string
    {
        $therapistId = (int) $request->therapist_id;
        $limit = (int) ($this->settings->findForTherapist($therapistId)?->max_upcoming_per_phone ?? 0);
        $upcoming = $this->requests->countUpcomingOnlineForPhone($therapistId, (string) $request->phone_hash, $this->clock->nowFor($therapistId));

        return $limit > 0 && $upcoming >= $limit
            ? trans_choice('booking.sheet.over_limit', $upcoming, ['count' => $upcoming, 'limit' => $limit])
            : null;
    }

    /**
     * The WhatsApp text, in the language the patient booked in (spec 10.7, decision 16). The day and time
     * read as on the booking pages (Levantine months, صباحاً or مساءً in Arabic), the therapist title is in
     * that language too, and every value goes through the same sanitizer as the WhatsApp templates
     * (spec 12.1.5) before the link builder cleans the whole text once more.
     */
    private function prefill(BookingRequest $request, string $name): string
    {
        $locale = BookingMessageText::normalizeLocale($request->locale);
        $start = CarbonImmutable::parse($request->date->toDateString().' '.substr((string) $request->start_time, 0, 5));
        $firstName = (string) (preg_split('/\s+/u', $name, 2, PREG_SPLIT_NO_EMPTY)[0] ?? '');
        $values = [
            'name' => $firstName,
            'therapist' => $request->therapist !== null ? BookingTherapistName::forLocale($request->therapist, $locale) : '',
            'day' => BookingPatientDate::day($start, $locale),
            'time' => BookingPatientDate::time($start->format('H:i'), $locale),
            'location' => (string) ($request->therapistLocation?->name ?? ''),
        ];

        return __('booking.prefill.request', $this->sanitizer->sanitize($values, array_fill_keys(array_keys($values), '')), $locale);
    }
}
