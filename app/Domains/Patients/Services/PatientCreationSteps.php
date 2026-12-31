<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Notifications\Events\Clinical\PatientCreated;
use App\Domains\Notifications\Events\Clinical\ReportsAccessRequested;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Domains\Users\Support\SystemActor;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The steps the physio and admin patient create flows share: input checks, the retried create
 * transaction, the guardian link and the therapist notifications.
 */
final class PatientCreationSteps
{
    private const int MAX_TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private readonly GuardianService $guardianService,
        private readonly AuditLogService $auditLogService,
        private readonly NotificationService $notificationService,
    ) {}

    public function validatePhones(AdminCreatePatientData|CreatePatientData $data): void
    {
        $validator = Validator::make([
            'phone' => $data->phone,
            'guardianPhone' => $data->guardianPhone,
        ], [
            'phone' => PhoneNumberRules::optional(),
            'guardianPhone' => PhoneNumberRules::optional(),
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
    }

    /**
     * A new patient needs a phone of their own or a complete guardian.
     *
     * @throws PatientContactRequiredException
     */
    public function assertContactPresent(AdminCreatePatientData|CreatePatientData $data): void
    {
        if (self::trimmedOrNull($data->phone) !== null || $this->hasCompleteGuardianSet($data)) {
            return;
        }

        throw new PatientContactRequiredException;
    }

    public function hasCompleteGuardianSet(AdminCreatePatientData|CreatePatientData $data): bool
    {
        return self::trimmedOrNull($data->guardianFirstName) !== null
            && self::trimmedOrNull($data->guardianLastName) !== null
            && self::trimmedOrNull($data->guardianPhone) !== null
            && self::trimmedOrNull($data->guardianRelationship) !== null;
    }

    /**
     * Runs the create transaction, retrying up to three attempts on a deadlock (40P01) or
     * serialization failure (40001).
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runCreateTransaction(callable $callback): mixed
    {
        $attempts = 0;

        while (true) {
            $attempts++;

            try {
                return DB::transaction($callback);
            } catch (QueryException $e) {
                if ($attempts >= self::MAX_TRANSACTION_ATTEMPTS || ! self::isRetryableConcurrencyFailure($e)) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Finds or creates the guardian account, links it to the new patient file and audits a new link.
     */
    public function linkGuardian(AdminCreatePatientData|CreatePatientData $data, Patient $patient): void
    {
        $resolution = $this->guardianService->resolveOrCreateGuardian(
            trim((string) $data->guardianFirstName),
            trim((string) $data->guardianLastName),
            trim((string) $data->guardianPhone),
            $data->guardianConfirmed,
        );

        $link = $this->guardianService->linkGuardianToPatient(
            $resolution->userId,
            (int) $patient->id,
            trim((string) $data->guardianRelationship),
        );

        if ($link->wasRecentlyCreated) {
            $this->auditLogService->log(
                AuditAction::PatientGuardianLinked,
                $patient,
                null,
                [],
                [
                    'patient_id' => (int) $patient->id,
                    'guardian_user_id' => $resolution->userId,
                    'relationship' => trim((string) $data->guardianRelationship),
                    'guardian_was_existing' => $resolution->wasExisting,
                ],
            );
        }
    }

    public function notifyPatientCreated(Patient $patient, int $therapistUserId): void
    {
        $patient->loadMissing('user');

        $fromUserId = SystemActor::userId();

        if ($fromUserId === null) {
            return;
        }

        $this->notificationService->notify(new PatientCreated(
            therapistUserId: $therapistUserId,
            fromUserId: $fromUserId,
            patientName: $patient->fullName(),
        ));
    }

    public function notifyReportsAccessRequested(Patient $patient, int $therapistUserId): void
    {
        $fromUserId = SystemActor::userId();

        if ($fromUserId === null) {
            return;
        }

        $patient->loadMissing('user');

        $this->notificationService->notify(new ReportsAccessRequested(
            therapistUserId: $therapistUserId,
            fromUserId: $fromUserId,
            patientName: $patient->fullName(),
        ));
    }

    public static function trimmedOrNull(?string $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }

    private static function isRetryableConcurrencyFailure(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? '');

        return $sqlState === '40P01' || $sqlState === '40001';
    }
}
