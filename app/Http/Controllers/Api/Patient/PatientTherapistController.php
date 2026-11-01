<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Patient therapist detail (Filament Patient/Pages/TherapistDetail). Read-only.
 */
final class PatientTherapistController
{
    public function show(Request $request, string $patient, PatientPortalService $portal, PatientPortalRepository $patients, PhoneDisplayFormatter $phones): JsonResponse
    {
        $viewer = $this->viewer($request);
        $record = $this->approvedRelationship($portal, $patients, $viewer, EncryptedId::decode($patient));
        $detail = $portal->findPatientForTherapistDetail((int) $record->id);
        $therapist = $detail->therapist;
        $rawName = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));

        $cases = $detail->injuries->map(function ($injury): array {
            $active = $injury->status === 'active';
            $latest = $injury->workout_sessions_max_session_date;

            return [
                'encryptedId' => EncryptedId::encode((int) $injury->id),
                'title' => $injury->title ?: 'Untitled case',
                'status' => $active ? 'active' : 'closed',
                'injuryDate' => $injury->injury_date?->format('M d, Y'),
                'endDate' => $injury->end_date?->format('M d, Y'),
                'sessionCount' => (int) ($injury->workout_sessions_count ?? 0),
                'latestSessionDate' => $latest !== null ? Carbon::parse($latest)->format('M j, Y') : null,
            ];
        })->all();

        return response()->json([
            'data' => [
                'pageTitle' => $rawName !== '' ? $rawName : 'Therapist',
                'therapist' => [
                    'name' => $rawName !== '' ? Str::title($rawName) : 'Your therapist',
                    'type' => $detail->therapist?->therapistProfile?->type?->value ?? 'Therapist',
                    'phone' => $therapist?->phone,
                    'phoneDisplay' => filled($therapist?->phone) ? $phones->format($therapist->phone) : null,
                    'email' => $therapist?->email,
                ],
                'fileNo' => $detail->file_no,
                'isActive' => $detail->injuries->contains(fn ($injury): bool => $injury->status === 'active'),
                'cases' => $cases,
            ],
        ]);
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        return $user;
    }

    private function approvedRelationship(PatientPortalService $portal, PatientPortalRepository $patients, User $viewer, int $patientId): Patient
    {
        $patient = $portal->findPatientById($patientId);
        abort_unless($patient instanceof Patient, 404);
        abort_unless($patients->userOwnsPatient((int) $viewer->id, $patientId), 403);
        abort_unless($patient->reports_access_status === PatientReportsAccessStatus::Approved, 403);

        return $patient;
    }
}
