<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Admin\UpdateGuardianContactAction;
use App\Domains\Patients\DTO\Patient\AdminUpdateGuardianContactData;
use App\Domains\Patients\Exceptions\GuardianPhoneRefusedException;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\PhysioPatientGuardianRules;
use App\Domains\Patients\Services\GuardianService;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\Physio\PatientGuardiansResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * A therapist adds, edits or removes the guardians of their own patient: a second parent, a typo in a name or
 * number, or the right one after a wrong link. Removing revokes the link and keeps the row, so the history stays.
 */
final class PhysioPatientGuardiansController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly GuardianService $guardians,
        private readonly AuditLogService $audit,
    ) {}

    public function index(string $patient): JsonResponse
    {
        return (new PatientGuardiansResource($this->rows($this->records->patient($patient))))
            ->additional(['phone_countries' => PhoneCountryHelper::options()])
            ->response();
    }

    public function store(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
        $validated = $request->validate(PhysioPatientGuardianRules::rules());

        try {
            DB::transaction(function () use ($validated, $record): void {
                $resolution = $this->guardians->resolveOrCreateGuardian(
                    trim((string) $validated['first_name']),
                    trim((string) $validated['last_name']),
                    trim((string) $validated['phone']),
                    (bool) ($validated['confirmed'] ?? false),
                );

                if ($resolution->userId === (int) $record->user_id) {
                    throw GuardianPhoneRefusedException::self();
                }

                $link = $this->guardians->linkGuardianToPatient($resolution->userId, (int) $record->id, $validated['relationship']);

                if ($link->wasRecentlyCreated) {
                    $this->audit->log('patient.guardian_linked', $record, (int) auth()->id(), [], [
                        'patient_id' => (int) $record->id,
                        'guardian_user_id' => $resolution->userId,
                        'relationship' => $validated['relationship'],
                        'guardian_was_existing' => $resolution->wasExisting,
                    ]);
                }
            });
        } catch (GuardianPhoneRefusedException $exception) {
            throw ValidationException::withMessages([
                $exception->confirmable ? 'confirmed' : 'phone' => $exception->getMessage(),
            ]);
        }

        return MutationResultResource::of(['saved' => true]);
    }

    /**
     * Fixes a guardian's name, number or relationship, through the admin's update (audit on a new number, pending
     * activation links dropped). A number that belongs to another account is refused by the users.phone unique index.
     */
    public function update(Request $request, string $patient, string $guardian, UpdateGuardianContactAction $action): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
        $link = GuardianPatient::query()
            ->active()
            ->where('patient_id', $record->id)
            ->findOrFail(EncryptedId::decode($guardian));
        $phone = app(PhoneE164Normalizer::class)->format((string) $request->input('phone', '')) ?? '';
        $validated = $request->merge(['phone' => $phone])->validate(PhysioPatientGuardianRules::rules());

        try {
            $action->execute(new AdminUpdateGuardianContactData(
                guardianPatientId: (int) $link->id,
                firstName: trim((string) $validated['first_name']),
                lastName: trim((string) $validated['last_name']),
                phone: $phone,
                relationship: $validated['relationship'],
            ), (int) $record->id, (int) auth()->id());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        return MutationResultResource::updated();
    }

    public function destroy(string $patient, string $guardian): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
        $link = GuardianPatient::query()
            ->active()
            ->where('patient_id', $record->id)
            ->findOrFail(EncryptedId::decode($guardian));

        DB::transaction(function () use ($link, $record): void {
            $link->markRevoked((int) auth()->id(), 'removed_by_therapist');
            $this->audit->log('patient.guardian_relationship_removed', $record, (int) auth()->id(), [
                'guardian_user_id' => (int) $link->guardian_user_id,
                'patient_id' => (int) $record->id,
                'relationship' => $link->relationship,
            ], []);
        });

        return MutationResultResource::of(['removed' => true]);
    }

    /**
     * @return Collection<int, GuardianPatient>
     */
    private function rows(Patient $record): Collection
    {
        return GuardianPatient::query()
            ->active()
            ->where('patient_id', $record->id)
            ->with('guardianUser')
            ->orderBy('id')
            ->get();
    }
}
