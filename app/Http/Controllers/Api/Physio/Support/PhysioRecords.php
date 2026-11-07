<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\SessionService;
use App\Domains\Users\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Resolves the `{patient}`, `{case}` and `{session}` route ids of the physio API within the acting
 * therapist's own records, then runs the policy for `$ability`. Not a global route binding: admin and
 * patient routes reuse the `{patient}` name with other scoping.
 */
final class PhysioRecords
{
    public const CLOSED = 'This case is closed. Reopen the case to make changes.';

    public function __construct(
        private readonly PatientService $patients,
        private readonly InjuryService $injuries,
        private readonly SessionService $sessions,
        private readonly PhysioCaseSessionGuard $guard,
    ) {}

    /** The signed-in physiotherapist; 403 for anyone else, and for an inactive one when `$requireActive`. */
    public static function therapist(bool $requireActive = false): User
    {
        $user = request()->user();
        abort_unless(
            $user instanceof User && $user->isPhysioTherapist() && (! $requireActive || (bool) $user->is_active),
            403,
        );

        return $user;
    }

    public function patient(string $patient, string $ability = 'view'): Patient
    {
        $patientId = EncryptedId::decode($patient);
        $therapistId = (int) auth()->id();
        $this->guard->authorizePatientOwnership($patientId, $therapistId);

        $record = $this->patients->findForTherapist($patientId, $therapistId);
        abort_if($record === null, 404);
        $record->loadMissing('user');
        abort_unless(auth()->user()?->can($ability, $record) ?? false, 403);

        return $record;
    }

    public function case(string $patient, string $case, string $ability = 'view'): Injury
    {
        $owner = $this->patient($patient, $ability);
        $caseId = EncryptedId::decode($case);
        $therapistId = (int) auth()->id();
        $this->guard->authorizeCaseOwnership($caseId, (int) $owner->user_id, $therapistId);

        $injury = $this->injuries->findForPatient($caseId, (int) $owner->user_id);
        abort_if($injury === null, 404);
        abort_unless((int) $injury->therapist_id === $therapistId, 403);
        abort_unless(auth()->user()?->can($ability, $injury) ?? false, 403);
        $injury->setRelation('patient', $owner);

        return $injury;
    }

    /** `case()` for a write: a closed case is a 422 on `case` with `$message`. */
    public function openCase(string $patient, string $case, string $message = self::CLOSED): Injury
    {
        $injury = $this->case($patient, $case, 'update');
        self::assertOpen($injury, $message);

        return $injury;
    }

    /** The 422 of `openCase()` for a case resolved another way (a document's case, a form field). */
    public static function assertOpen(Injury $case, string $message = self::CLOSED): void
    {
        if (CaseMutationGuard::isClosed($case)) {
            throw ValidationException::withMessages(['case' => $message]);
        }
    }

    /** A session of `$case`, already resolved through `case()`; 404 when it belongs to another case. */
    public function session(Injury $case, string $session, string $ability = 'view'): WorkoutSession
    {
        $row = $this->sessions->findById(EncryptedId::decode($session));
        abort_if($row === null || (int) $row->injury_id !== (int) $case->id, 404);
        abort_unless(auth()->user()?->can($ability, $row) ?? false, 403);

        return $row;
    }
}
