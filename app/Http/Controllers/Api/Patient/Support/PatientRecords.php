<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Services\PatientRecordAccessGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;

/**
 * Resolves the route ids of the patient API to records the signed-in patient (or an active guardian of
 * the patient) owns, with reports access approved. The check itself is PatientRecordAccessGuard, which
 * the PDF exports and inline report views use too: unknown ids are 404, someone else's 403.
 */
final class PatientRecords
{
    public function __construct(
        private readonly PatientRecordAccessGuard $access,
    ) {}

    /** The signed-in patient; 403 for anyone else. */
    public static function viewer(): User
    {
        $user = request()->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        return $user;
    }

    /** A patient row (one therapist relationship) of the viewer. */
    public function relationship(User $viewer, string $patient): Patient
    {
        return $this->access->patient((int) $viewer->id, EncryptedId::decode($patient));
    }

    /**
     * A case of the viewer, with the patient row of its therapist relationship. `$closedOnly`: an open case is 403.
     *
     * @return array{0: Injury, 1: Patient}
     */
    public function case(User $viewer, string $injury, bool $closedOnly = false): array
    {
        return $this->access->case((int) $viewer->id, EncryptedId::decode($injury), $closedOnly);
    }

    /**
     * A session of the viewer, with its case.
     *
     * @return array{0: WorkoutSession, 1: Injury}
     */
    public function session(User $viewer, string $session): array
    {
        return $this->access->session((int) $viewer->id, EncryptedId::decode($session));
    }
}
