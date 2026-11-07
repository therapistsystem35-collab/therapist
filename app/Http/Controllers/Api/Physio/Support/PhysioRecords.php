<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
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

    /** One of the therapist's patients, with its user. Another therapist's patient (or an unknown id) is 403. */
    public function patient(string $patient, string $ability = 'view'): Patient
    {
        $record = $this->patients->findForTherapist(EncryptedId::decode($patient), (int) auth()->id());
        abort_if($record === null, 403);
        abort_unless(auth()->user()?->can($ability, $record) ?? false, 403);

        return $record;
    }

    /** A case of `patient()` that this therapist opened; any other case id is 403. */
    public function case(string $patient, string $case, string $ability = 'view'): Injury
    {
        $owner = $this->patient($patient, $ability);

        $injury = $this->injuries->findForPatient(EncryptedId::decode($case), (int) $owner->user_id);
        abort_if($injury === null, 403);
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
