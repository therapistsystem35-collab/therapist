<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Admin\UpdateGuardianContactAction;
use App\Domains\Patients\DTO\Patient\AdminUpdateGuardianContactData;
use App\Domains\Patients\Exceptions\GuardianPhoneRefusedException;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Requests\PhysioPatientGuardianRules;
use App\Domains\Patients\Services\GuardianService;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\PatientRecord\PatientGuardianData;
use App\Http\Data\Shared\PhoneCountryData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
    ) {}

    public function index(string $patient): JsonResponse
    {
        return new JsonResponse([
            'data' => $this->rows($this->records->patient($patient))->map(PatientGuardianData::forLink(...))->values()->all(),
            'phone_countries' => PhoneCountryData::options(),
        ]);
    }

    public function store(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');
        $validated = $request->validate(PhysioPatientGuardianRules::rules());

        try {
            $this->guardians->addGuardianToPatient(
                $record,
                (string) $validated['first_name'],
                (string) $validated['last_name'],
                (string) $validated['phone'],
                $validated['relationship'],
                (bool) ($validated['confirmed'] ?? false),
                (int) auth()->id(),
            );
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

        $this->guardians->removeGuardianFromPatient($link, $record, (int) auth()->id());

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
