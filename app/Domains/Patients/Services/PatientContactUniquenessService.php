<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\Repositories\PatientIdentityAccessRepository;
use App\Domains\Patients\Support\PatientUniqueConstraint;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one phone/email uniqueness check for identity writes (shared service and admin edit).
 * Both failures surface as a 422 on `phone` / `email`.
 */
final class PatientContactUniquenessService
{
    public function __construct(
        private readonly PatientIdentityAccessRepository $accessRepository,
    ) {}

    public function assertAvailable(int $userId, ?string $phone, ?string $email): void
    {
        if ($phone !== null && trim($phone) !== '' && $this->accessRepository->phoneTakenByAnotherUser($phone, $userId)) {
            throw ValidationException::withMessages([
                'phone' => PatientUniqueConstraint::phoneInUseByAnotherAccountMessage(),
            ]);
        }

        if ($email !== null && trim($email) !== '' && $this->accessRepository->emailTakenByAnotherUser($email, $userId)) {
            throw ValidationException::withMessages([
                'email' => PatientUniqueConstraint::emailInUseByAnotherAccountMessage(),
            ]);
        }
    }

    /**
     * Run the users write in a savepoint so a 23505 from a race maps to the same 422
     * without aborting the caller's transaction.
     */
    public function guardWrite(Closure $write): void
    {
        try {
            DB::transaction($write);
        } catch (UniqueConstraintViolationException $exception) {
            if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_PHONE)) {
                throw ValidationException::withMessages([
                    'phone' => PatientUniqueConstraint::phoneInUseByAnotherAccountMessage(),
                ]);
            }

            if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_EMAIL)) {
                throw ValidationException::withMessages([
                    'email' => PatientUniqueConstraint::emailInUseByAnotherAccountMessage(),
                ]);
            }

            throw $exception;
        }
    }
}
