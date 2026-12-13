<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as R;
use App\Domains\Booking\DTO\BookingAcceptOptions as Options;
use App\Domains\Booking\Enums\BookingAcceptResolution as Choice;
use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingPhone;
use App\Domains\Booking\Support\BookingText;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Exceptions\GuardianPhoneRefusedException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Requests\StorePhysioPatientRules;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Users\Models\User;

/**
 * Spec 11.1 step 4: which patients row a therapist accept books for, and what the therapist may
 * choose. options() is read by the pending sheet and worked out again by resolve() inside the accept
 * transaction, after the therapist lock, from the phone's owner as it is now. A choice that is not
 * offered any more is refused, never mapped to something else.
 *
 * The only things it may create (rule 6) are a new patient, a patients row that links an existing
 * user to this therapist, or a dependent with a guardian link. A removed file comes back only through
 * "Restore old file", and that restore counts toward the plan patient limit (edges 35, 36). A
 * returning, linked or restored file is never edited.
 *
 * resolve() returns the patient id, or an AcceptBookingRequestResult that stops the accept. A failure
 * here has created nothing.
 */
final class BookingPatientResolver
{
    /** The relationship words the Add patient form stores, so a booking dependent reads the same on the profile. */
    public const array RELATIONSHIPS = StorePhysioPatientRules::GUARDIAN_RELATIONSHIPS;

    public function __construct(
        private readonly ReturningPatientMatcher $matcher,
        private readonly BookingPhoneService $phones,
        private readonly PatientService $patientService,
    ) {}

    public function options(BookingRequest $request): Options
    {
        $phone = $this->phone($request);

        return $phone !== null
            ? $this->optionsFor($request, $phone, $this->phones->findPhoneOwner($phone))
            : new Options(Options::INVALID_PHONE, []);
    }

    public function resolve(BookingRequest $request, AcceptBookingRequestData $data): int|R
    {
        $therapistId = (int) $request->therapist_id;
        $phone = $this->phone($request);

        if ($phone === null) {
            return new R(R::INVALID_INPUT, __('booking.accept.error_phone'));
        }

        $owner = $this->phones->findPhoneOwner($phone);
        $options = $this->optionsFor($request, $phone, $owner);

        if (! in_array($data->resolution, $options->choices, true)) {
            return new R(R::CHOICE_REQUIRED, __($data->resolution === Choice::Auto ? 'booking.accept.error_choose' : 'booking.accept.error_changed'));
        }

        return match ($data->resolution) {
            Choice::Auto => $request->patient_id !== null
                ? (int) $request->patient_id
                : $this->createPerson($therapistId, $request, $data, (string) $request->phone_e164),
            Choice::BookFile => $this->bookFile($options, $data->patientId),
            Choice::LinkExisting => $this->create($therapistId, $this->existingPerson($therapistId, $owner), (int) $owner->id),
            Choice::CreateDependent => $this->createDependent($therapistId, $request, $data, $owner),
            Choice::RestoreFile => $this->restore($therapistId, (int) $options->removedFile['id']),
            Choice::CreateNew => $options->removedFile !== null
                // A new file for the same person, next to the removed one, which stays as it is.
                ? $this->create($therapistId, $this->existingPerson($therapistId, null), (int) $options->removedFile['userId'])
                // A new person. A staff account's number is never put on a patient, so that one has no phone.
                : $this->createPerson($therapistId, $request, $data, $owner === null ? (string) $request->phone_e164 : null),
        };
    }

    private function optionsFor(BookingRequest $request, BookingPhone $phone, ?User $owner): Options
    {
        $therapistId = (int) $request->therapist_id;
        $hasOwner = $owner !== null;
        $unresolvable = false;

        // 4.1 Returning with a chosen file.
        if ($request->patient_id !== null) {
            if ($this->matcher->isCandidate($therapistId, $phone->comparable, (int) $request->patient_id)) {
                return new Options(Options::READY, [Choice::Auto], phoneHasOwner: $hasOwner);
            }

            // Edge 35: a removed file is never restored silently, the therapist picks.
            $removed = $this->matcher->removedFile($therapistId, (int) $request->patient_id);

            if ($removed !== null) {
                return new Options(Options::REMOVED_FILE, [Choice::RestoreFile, Choice::CreateNew], removedFile: $removed, unresolvable: true, phoneHasOwner: $hasOwner);
            }

            // Not reachable from the phone any more: go on like a new patient on this phone.
            $unresolvable = true;
        }

        // 4.3 No owner. A booking for someone else is never turned into an account on the booker's number
        // without the therapist saying so. A "me" booking is one click, with "as a dependent" still possible.
        if ($owner === null) {
            if ($unresolvable) {
                return new Options(Options::NEW_FILE_ONLY, [Choice::CreateNew], unresolvable: true, createNewNeedsName: true);
            }

            if ($request->patient_id !== null) {
                return new Options(Options::READY, [Choice::Auto]);
            }

            return $this->forSomeoneElse($request)
                ? new Options(Options::SOMEONE_ELSE, [Choice::CreateDependent, Choice::CreateNew], createNewNeedsName: true)
                : new Options(Options::READY, [Choice::Auto, Choice::CreateDependent]);
        }

        // A therapist or admin account is never linked or made a guardian.
        if (! $owner->isPatient()) {
            return new Options(Options::STAFF_ACCOUNT, [Choice::CreateNew], unresolvable: $unresolvable, createNewNeedsName: true, phoneHasOwner: true);
        }

        // 4.2 The phone has an owner. Live files here are booked as they are: the owner's own, or a
        // dependent's. The guardian's own record is never linked when the phone only reaches a child.
        $files = $this->matcher->reachableFiles($therapistId, $phone->comparable, (int) config('booking.accept_files_listed'));

        if ($files !== []) {
            $ownerIsPatientHere = in_array(true, array_column($files, 'own'), true);

            // A guardian who is not a patient here yet can get a file of their own. CreateNew saves no
            // phone: one account per adult number.
            return new Options(
                Options::FILES,
                [Choice::BookFile, Choice::CreateDependent, ...($ownerIsPatientHere ? [] : [Choice::LinkExisting]), Choice::CreateNew],
                files: $files,
                ownerIsPatientHere: $ownerIsPatientHere,
                unresolvable: $unresolvable,
                phoneHasOwner: true,
                createNewNeedsName: true,
            );
        }

        // 4.2.1 The owner's own file here, or a linked dependent's, was removed (edge 35).
        $removed = $this->matcher->removedFileForPhone($therapistId, $phone->comparable);

        if ($removed !== null) {
            return new Options(Options::REMOVED_FILE, [Choice::RestoreFile, Choice::CreateNew], removedFile: $removed, unresolvable: $unresolvable, phoneHasOwner: true);
        }

        return new Options(Options::ACCOUNT, [Choice::LinkExisting, Choice::CreateDependent, Choice::CreateNew], unresolvable: $unresolvable, phoneHasOwner: true, createNewNeedsName: true);
    }

    private function forSomeoneElse(BookingRequest $request): bool
    {
        return $request->booking_for !== null && $request->booking_for !== BookingForWhom::Me;
    }

    private function bookFile(Options $options, ?int $patientId): int|R
    {
        return in_array($patientId, array_column($options->files, 'id'), true)
            ? (int) $patientId
            : new R(R::CHOICE_REQUIRED, __('booking.accept.error_changed'));
    }

    /**
     * A new patients row for an existing person. The user row is untouched, so only the practice flags
     * of the DTO are read. Never restores a removed file of theirs.
     */
    private function existingPerson(int $therapistId, ?User $owner): CreatePatientData
    {
        return new CreatePatientData(
            therapistUserId: $therapistId,
            firstName: (string) $owner?->first_name,
            middleName: null,
            lastName: (string) $owner?->last_name,
            dateOfBirth: '',
            gender: '',
            phone: $owner?->phone,
        );
    }

    /**
     * A new user and file from the name. Date of birth, gender and email stay empty for the therapist.
     */
    private function createPerson(int $therapistId, BookingRequest $request, AcceptBookingRequestData $data, ?string $phone): int|R
    {
        $name = $this->name($request, $data);

        if ($name === null) {
            return new R(R::INVALID_INPUT, __('booking.accept.error_name'));
        }

        return $this->create($therapistId, new CreatePatientData(
            therapistUserId: $therapistId,
            firstName: $name['first'],
            middleName: null,
            lastName: $name['last'],
            dateOfBirth: '',
            gender: '',
            phone: $phone,
        ), null, requireContact: $phone !== null);
    }

    private function createDependent(int $therapistId, BookingRequest $request, AcceptBookingRequestData $data, ?User $owner): int|R
    {
        $name = $this->name($request, $data);

        if ($name === null) {
            return new R(R::INVALID_INPUT, __('booking.accept.error_name'));
        }

        $relationship = trim((string) $data->relationship);

        if (! in_array($relationship, self::RELATIONSHIPS, true)) {
            return new R(R::INVALID_INPUT, __('booking.accept.error_relationship'));
        }

        $note = BookingText::line($data->relationshipNote);
        $max = (int) config('booking.relationship_note_max_length');

        if (mb_strlen($note) > $max) {
            return new R(R::INVALID_INPUT, __('booking.accept.error_note', ['max' => $max]));
        }

        // The guardian: the account that owns the phone, else the person who booked, created as a guardian
        // only account on it. The patient never gets the number.
        if ($owner !== null) {
            $guardian = [(string) $owner->first_name, (string) $owner->last_name, (string) $owner->phone];
        } else {
            $typed = trim((string) $data->guardianName) !== '' ? (string) $data->guardianName : (string) $request->booker_name;
            $parts = preg_split('/\s+/u', trim($typed), 2, PREG_SPLIT_NO_EMPTY) ?: [];

            if (count($parts) < 2 && trim($typed) === '') {
                return new R(R::INVALID_INPUT, __('booking.accept.error_guardian_name'));
            }

            $guardian = [$parts[0], $parts[1] ?? $parts[0], (string) $request->phone_e164];
        }

        // No phone of their own: the guardian mechanism links the guardian (found by phone).
        // The note rides on the relationship, the one place the profile shows it: "other (aunt)".
        return $this->create($therapistId, new CreatePatientData(
            therapistUserId: $therapistId,
            firstName: $name['first'],
            middleName: null,
            lastName: $name['last'],
            dateOfBirth: '',
            gender: '',
            phone: null,
            guardianFirstName: $guardian[0],
            guardianLastName: $guardian[1],
            guardianPhone: $guardian[2],
            guardianRelationship: $note !== '' ? $relationship.' ('.$note.')' : $relationship,
            // The requester proved this number with the code, so it cannot be a mistyped one.
            guardianConfirmed: true,
        ), null);
    }

    private function restore(int $therapistId, int $patientId): int|R
    {
        try {
            $patient = $this->patientService->restoreForTherapist($patientId, $therapistId);
        } catch (PatientLimitExceededException) {
            return new R(R::PLAN_LIMIT, __('booking.accept.error_plan_limit'));
        }

        return $patient !== null
            ? (int) $patient->id
            : new R(R::PATIENT_UNRESOLVABLE, __('booking.accept.error_restore'));
    }

    private function create(int $therapistId, CreatePatientData $data, ?int $existingUserId, bool $requireContact = true): int|R
    {
        try {
            $patient = $this->patientService->createForTherapist(
                $data,
                $therapistId,
                $existingUserId,
                restoreRemovedFile: false,
                requireContact: $requireContact,
            );
        } catch (PatientLimitExceededException) {
            return new R(R::PLAN_LIMIT, __('booking.accept.error_plan_limit'));
        } catch (GuardianPhoneRefusedException $exception) {
            return new R(R::INVALID_INPUT, $exception->getMessage());
        }

        return (int) $patient->id;
    }

    private function phone(BookingRequest $request): ?BookingPhone
    {
        try {
            return $this->phones->parse((string) $request->phone_e164);
        } catch (InvalidBookingPhoneException) {
            return null;
        }
    }

    /**
     * The name the therapist confirmed in the dialog, else the one the requester typed. A returning
     * request never had one.
     *
     * @return array{first: string, last: string}|null
     */
    private function name(BookingRequest $request, AcceptBookingRequestData $data): ?array
    {
        $typed = trim((string) $data->fullName);
        $parts = preg_split('/\s+/u', $typed !== '' ? $typed : trim((string) $request->full_name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($parts === []) {
            return null;
        }

        return ['first' => array_shift($parts), 'last' => implode(' ', $parts)];
    }
}
