<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface;

/**
 * Lookups behind the patient identity lock: who follows a user, and whether
 * a phone/email already belongs to another account.
 */
interface IPatientIdentityAccessRepository
{
    /** A live (not soft-deleted) patients row links this therapist to the user. */
    public function therapistFollowsUser(int $therapistUserId, int $userId): bool;

    /** A live patients row links the user to any other therapist, deactivated rows included. */
    public function userFollowedByAnotherTherapist(int $userId, int $therapistUserId): bool;

    public function phoneTakenByAnotherUser(string $phone, int $userId): bool;

    public function emailTakenByAnotherUser(string $email, int $userId): bool;
}
