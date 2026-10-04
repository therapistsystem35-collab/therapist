<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingIntake;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Users\Models\User;

/**
 * Spec 11.1 step 4: which patients row a therapist accept books for. Runs inside the accept
 * transaction. The only things it may create (rule 6) are a new patient, a patients row that
 * links an existing user to this therapist, or a dependent with a guardian link. A returning,
 * linked or restored file is never edited.
 *
 * Returns the patient id, or an AcceptBookingRequestResult that stops the accept. A failure
 * here has created nothing.
 */
final class BookingPatientResolver
{
    public function __construct(
        private readonly IReturningPatientMatcher $matcher,
        private readonly BookingPhoneService $phones,
        private readonly PatientService $patientService,
    ) {}

    public function resolve(BookingRequest $request, AcceptBookingRequestData $data): int|AcceptBookingRequestResult
    {
        $therapistId = (int) $request->therapist_id;

        try {
            $comparable = $this->phones->parse((string) $request->phone_e164)->comparable;
        } catch (InvalidBookingPhoneException) {
            return new AcceptBookingRequestResult(AcceptBookingRequestResult::INVALID_INPUT, 'The phone number on this request is not valid any more. Reject it and ask the patient to book again.');
        }

        // 4.1 Returning with a chosen file.
        if ($request->patient_id !== null) {
            if ($this->matcher->isCandidate($therapistId, $comparable, (int) $request->patient_id)) {
                return (int) $request->patient_id;
            }

            // Soft deleted since the request (edge 35), or not reachable any more. The only way on is to
            // treat the request like a new patient: link the phone owner's file or create a dependent.
            if ($data->resolution === BookingAcceptResolution::Auto) {
                return new AcceptBookingRequestResult(
                    AcceptBookingRequestResult::PATIENT_UNRESOLVABLE,
                    'This patient file is no longer available. Reject the request, link the phone owner, or create a dependent.',
                );
            }
        }

        $name = $this->splitName($request->full_name ?: $data->fullName);

        if ($name === null) {
            return new AcceptBookingRequestResult(AcceptBookingRequestResult::INVALID_INPUT, 'Enter the patient name to create a new file.');
        }

        $owner = $this->phones->findPhoneOwner($this->phones->parse((string) $request->phone_e164));

        // 4.2 The phone has an owner: the therapist must choose.
        if ($owner !== null) {
            return match ($data->resolution) {
                BookingAcceptResolution::LinkExisting => $this->linkExisting($therapistId, $owner, $request),
                BookingAcceptResolution::CreateDependent => $this->createDependent($therapistId, $owner, $name, $data->relationship, $request),
                default => new AcceptBookingRequestResult(
                    AcceptBookingRequestResult::CHOICE_REQUIRED,
                    'This phone number already belongs to a TheraLink user. Choose "Link to existing" or "Create as dependent".',
                ),
            };
        }

        // 4.3 No owner: name and phone only. Date of birth, gender and email stay empty for the therapist.
        return $this->create($therapistId, new CreatePatientData(
            therapistUserId: $therapistId,
            firstName: $name['first'],
            middleName: null,
            lastName: $name['last'],
            dateOfBirth: '',
            gender: '',
            phone: (string) $request->phone_e164,
        ), null, $request);
    }

    private function linkExisting(int $therapistId, User $owner, BookingRequest $request): int|AcceptBookingRequestResult
    {
        // createForTherapist returns a reloaded row, so wasRecentlyCreated cannot tell a new link from an
        // existing or restored one. Ask first: a row for this user and therapist, trashed or not, means the
        // accept links or restores and must not write intake (spec rule 6).
        $existedBefore = Patient::withTrashed()->where('user_id', $owner->id)->where('therapist_id', $therapistId)->exists();

        // The user row is untouched. createForTherapist creates or restores the link for this therapist.
        return $this->create($therapistId, new CreatePatientData(
            therapistUserId: $therapistId,
            firstName: (string) $owner->first_name,
            middleName: null,
            lastName: (string) $owner->last_name,
            dateOfBirth: '',
            gender: '',
            phone: (string) $owner->phone,
        ), (int) $owner->id, $request, createsRow: ! $existedBefore);
    }

    /**
     * @param  array{first: string, last: string}  $name
     */
    private function createDependent(int $therapistId, User $owner, array $name, ?string $relationship, BookingRequest $request): int|AcceptBookingRequestResult
    {
        $relationship = trim((string) $relationship);

        if ($relationship === '') {
            return new AcceptBookingRequestResult(AcceptBookingRequestResult::INVALID_INPUT, 'Pick the relationship, for example mother or father.');
        }

        // No phone of their own: the guardian mechanism links the owner (found by phone) as guardian.
        return $this->create($therapistId, new CreatePatientData(
            therapistUserId: $therapistId,
            firstName: $name['first'],
            middleName: null,
            lastName: $name['last'],
            dateOfBirth: '',
            gender: '',
            phone: null,
            guardianFirstName: (string) $owner->first_name,
            guardianLastName: (string) $owner->last_name,
            guardianPhone: (string) $owner->phone,
            guardianRelationship: $relationship,
        ), null, $request);
    }

    private function create(int $therapistId, CreatePatientData $data, ?int $existingUserId, BookingRequest $request, bool $createsRow = true): int|AcceptBookingRequestResult
    {
        try {
            $patient = $this->patientService->createForTherapist($data, $therapistId, $existingUserId);
        } catch (PatientLimitExceededException) {
            return new AcceptBookingRequestResult(
                AcceptBookingRequestResult::PLAN_LIMIT,
                "You've reached your plan's patient limit. Upgrade or reject this request.",
            );
        }

        $this->copyIntake($patient, $request, $createsRow);

        return (int) $patient->id;
    }

    /**
     * Spec 11.1 step 6 and rule 6: intake goes only into a patients row this accept just inserted. A new
     * user (no owner, or a dependent) always gets a new row. Linking an existing user gets one only when no
     * row existed for that user and therapist, trashed or not. Eloquent only, so the encrypted casts apply.
     * Pain area, level and progression stay on the request.
     */
    private function copyIntake(Patient $patient, BookingRequest $request, bool $createsRow): void
    {
        $intake = $request->intake;

        if (! $createsRow || ! is_array($intake) || $intake === []) {
            return;
        }

        $fields = BookingIntake::patientFields($intake);

        if ($fields !== []) {
            $patient->forceFill($fields)->save();
        }
    }

    /**
     * @return array{first: string, last: string}|null
     */
    private function splitName(?string $fullName): ?array
    {
        $parts = preg_split('/\s+/u', trim((string) $fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($parts === []) {
            return null;
        }

        return ['first' => array_shift($parts), 'last' => implode(' ', $parts)];
    }
}
