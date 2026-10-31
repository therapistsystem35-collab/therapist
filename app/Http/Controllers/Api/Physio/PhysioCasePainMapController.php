<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Injuries\Actions\SavePainMapAction;
use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\Exceptions\PainMapCannotBeSavedException;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Services\PatientService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PhysioCasePainMapController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function show(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        $injury->loadMissing('painPoints');

        return response()->json([
            'data' => $this->payload($injury->painPoints->all(), (string) ($injury->status ?? 'active')),
        ]);
    }

    public function update(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
        PhysioCaseSessionGuard $guard,
        SavePainMapAction $savePainMap,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('update', $injury);
        $this->assertCaseOpenForSpa($guard, $injury);

        $validated = $request->validate([
            'points' => ['present', 'array', 'max:50'],
            'points.*.x' => ['required', 'numeric', 'between:0,1'],
            'points.*.y' => ['required', 'numeric', 'between:0,1'],
            'points.*.severity' => ['required', 'string', Rule::in(['mild', 'moderate', 'severe'])],
        ]);

        $points = array_map(
            static fn (array $point): array => [
                'x' => (float) $point['x'],
                'y' => (float) $point['y'],
                'severity' => (string) $point['severity'],
            ],
            $validated['points'],
        );

        try {
            $updated = $savePainMap->execute(new SavePainMapData(
                injuryId: (int) $injury->id,
                therapistUserId: $therapistId,
                patientUserId: (int) $ownedPatient->user_id,
                points: $points,
            ));
        } catch (PainMapCannotBeSavedException $exception) {
            throw ValidationException::withMessages([
                'points' => [$exception->getMessage()],
            ]);
        }

        $updated->loadMissing('painPoints');

        return response()->json([
            'data' => $this->payload($updated->painPoints->all(), (string) ($updated->status ?? 'active')),
        ]);
    }

    /**
     * @param  list<object>  $points
     * @return array{points: list<array{x: float, y: float, severity: string}>, readonly: bool, status: string}
     */
    private function payload(array $points, string $status): array
    {
        return [
            'status' => $status,
            'readonly' => $status === 'closed',
            'points' => array_values(array_map(
                static fn (object $point): array => [
                    'x' => (float) $point->x,
                    'y' => (float) $point->y,
                    'severity' => (string) $point->severity,
                ],
                $points,
            )),
        ];
    }
}
