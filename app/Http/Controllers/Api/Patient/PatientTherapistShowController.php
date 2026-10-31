<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Http\Controllers\Api\Patient\Concerns\ResolvesPatientPortalContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class PatientTherapistShowController extends Controller
{
    use ResolvesPatientPortalContext;

    public function __invoke(
        Request $request,
        string $patient,
        PatientPortalService $portal,
        PatientPortalRepository $repository,
        PhoneDisplayFormatter $phones,
    ): JsonResponse {
        $viewerId = (int) $request->user()?->getAuthIdentifier();
        $owned = $this->resolveOwnedPatientRelationship(
            $patient,
            $viewerId,
            $portal,
            $repository,
            requireApproved: true,
        );

        $detail = $portal->findPatientForTherapistDetail((int) $owned->id);
        $therapist = $detail->therapist;
        $name = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));
        $phone = $therapist?->phone;

        $cases = $detail->injuries
            ->map(static function (Injury $injury): array {
                return [
                    'id' => EncryptedId::encode((int) $injury->id),
                    'title' => (string) ($injury->title ?: 'Untitled case'),
                    'status' => (string) ($injury->status ?? 'active'),
                    'injury_date' => $injury->injury_date?->format('Y-m-d'),
                    'end_date' => $injury->end_date?->format('Y-m-d'),
                    'session_count' => (int) ($injury->workout_sessions_count ?? 0),
                    'latest_session_date' => $injury->workout_sessions_max_session_date
                        ? (string) $injury->workout_sessions_max_session_date
                        : null,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $detail->id),
                'therapist' => [
                    'name' => $name !== '' ? $name : 'Therapist',
                    'type' => $detail->therapist?->therapistProfile?->type?->value
                        ?? $detail->therapist?->therapistProfile?->type
                        ?? null,
                    'email' => $therapist?->email,
                    'phone' => $phone,
                    'phone_display' => filled($phone) ? $phones->format((string) $phone) : null,
                ],
                'has_active_case' => $detail->injuries->contains(
                    static fn (Injury $injury): bool => (string) $injury->status === 'active',
                ),
                'cases' => $cases,
            ],
        ]);
    }
}
