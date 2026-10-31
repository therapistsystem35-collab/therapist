<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Finance\Actions\RecordSessionPaymentAction;
use App\Domains\Finance\DTO\RecordSessionPaymentData;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\Services\SessionService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioSessionPaymentController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function __invoke(
        Request $request,
        string $patient,
        string $case,
        string $session,
        PatientService $patients,
        InjuryService $injuries,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
        RecordSessionPaymentAction $recordPayment,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        $model = $this->resolveOwnedSession($injury, $session, $sessions, $guard);
        Gate::authorize('update', $model);
        Gate::authorize('create', Transaction::class);
        $this->assertCaseOpenForSpa($guard, $injury);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'transaction_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $sessionDate = $model->session_date?->format('Y-m-d') ?? (string) $model->session_date;

        $transaction = $recordPayment->execute(new RecordSessionPaymentData(
            patientId: (int) $ownedPatient->id,
            patientName: $ownedPatient->fullName(),
            sessionDate: $sessionDate,
            amount: (float) $validated['amount'],
            transactionDate: (string) ($validated['transaction_date'] ?? $sessionDate),
            therapistId: $therapistId,
        ));

        return response()->json([
            'data' => [
                'id' => (int) $transaction->id,
                'amount' => (float) $transaction->amount,
            ],
        ], 201);
    }
}
