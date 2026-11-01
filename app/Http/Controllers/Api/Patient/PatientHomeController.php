<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Patient home (Filament Patient/Pages/Reports). Authorize, then the existing portal service.
 */
final class PatientHomeController
{
    public function show(
        Request $request,
        PatientPortalService $portal,
        BookingPortalService $booking,
        PhoneDisplayFormatter $phones,
    ): JsonResponse {
        $viewer = $this->viewer($request);
        $this->promoteOncePerSession($viewer, $portal);

        return response()->json(['data' => $this->payload($viewer, $portal, $booking, $phones)]);
    }

    public function approve(Request $request, string $patient, PatientPortalService $portal, BookingPortalService $booking, PhoneDisplayFormatter $phones): JsonResponse
    {
        $viewer = $this->viewer($request);
        $record = $this->relationship($portal, $patient);
        Gate::authorize('updateReportsAccess', $record);

        $portal->approveReportsAccess((int) $record->id, (int) $viewer->id);

        return response()->json(['data' => $this->payload($viewer, $portal, $booking, $phones)]);
    }

    public function decline(Request $request, string $patient, PatientPortalService $portal): Response
    {
        $viewer = $this->viewer($request);
        $record = $this->relationship($portal, $patient);
        Gate::authorize('updateReportsAccess', $record);

        $portal->declineReportsAccess((int) $record->id, (int) $viewer->id);

        return response()->noContent();
    }

    public function dismissNotice(Request $request, string $patient, PatientPortalService $portal): Response
    {
        $viewer = $this->viewer($request);
        $id = EncryptedId::decode($patient);
        $visible = $portal->listVisiblePatientsForViewer((int) $viewer->id);

        if (! $visible->contains('id', $id)) {
            return response()->noContent();
        }

        $record = $portal->findPatientWithUser($id);
        Gate::authorize('updateReportsAccess', $record);
        $portal->dismissCareTeamNotice($id, (int) $viewer->id);

        return response()->noContent();
    }

    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        return $user;
    }

    private function promoteOncePerSession(User $viewer, PatientPortalService $portal): void
    {
        $sessionKey = 'patient_portal_promoted_'.$viewer->id;

        if (session()->has($sessionKey)) {
            return;
        }

        session()->put($sessionKey, true);
        $portal->promoteNotApplicableReportsAccessForPortalViewer((int) $viewer->id);
    }

    private function relationship(PatientPortalService $portal, string $encrypted): Patient
    {
        return $portal->findPatientWithUser(EncryptedId::decode($encrypted));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $viewer, PatientPortalService $portal, BookingPortalService $booking, PhoneDisplayFormatter $phones): array
    {
        $visible = $portal->listVisiblePatientsForViewer((int) $viewer->id);
        $visible->loadMissing(['user', 'therapist.therapistProfile']);

        $activeIds = $portal->activeRelationshipPatientIds($visible);
        $caseCounts = $portal->injuryCountsByPatientId($visible);
        $owns = app(PatientPortalRepository::class);

        $relationships = $visible
            ->filter(fn (Patient $patient): bool => $patient->reports_access_status !== PatientReportsAccessStatus::Declined)
            ->sortByDesc(fn (Patient $patient): bool => in_array((int) $patient->id, $activeIds, true))
            ->values()
            ->map(function (Patient $patient) use ($viewer, $activeIds, $caseCounts, $phones, $owns): array {
                $status = $patient->reports_access_status;
                $therapist = $patient->therapist;
                $name = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));
                $countdown = $status === PatientReportsAccessStatus::Pending
                    ? $this->countdown($patient, (int) $viewer->id, $owns)
                    : null;

                return [
                    'encryptedId' => EncryptedId::encode((int) $patient->id),
                    'status' => $status->value,
                    'therapist' => [
                        'name' => $name !== '' ? Str::title($name) : 'Your therapist',
                        'type' => $therapist?->therapistProfile?->type?->value,
                        'phone' => $therapist?->phone,
                        'phoneDisplay' => $phones->format($therapist?->phone),
                        'email' => $therapist?->email,
                    ],
                    'isActive' => in_array((int) $patient->id, $activeIds, true),
                    'caseCount' => (int) ($caseCounts[(int) $patient->id] ?? 0),
                    'countdown' => $countdown,
                    'expired' => $countdown === 'Expired',
                ];
            })
            ->all();

        $ward = $visible->first(fn (Patient $patient): bool => (int) $patient->user_id !== (int) $viewer->id);
        $firstName = trim((string) ($ward?->user?->first_name ?? ''));

        $notices = $portal->pendingCareTeamNoticesForPatients($visible, (int) $viewer->id)
            ->map(fn (array $item): array => [
                'patientId' => EncryptedId::encode((int) $item['patient']->id),
                'title' => (string) $item['notice']->title,
                'message' => (string) ($item['notice']->message ?? ''),
            ])
            ->all();

        return [
            'guardian' => $firstName !== '' ? ['firstName' => $firstName] : null,
            'notices' => $notices,
            'canBook' => (bool) config('booking.enabled') && $booking->hasBookableTherapist($viewer),
            'stats' => [
                'therapists' => $visible->count(),
                'active' => count($activeIds),
                'files' => $portal->totalFilesCountForPatients($visible),
            ],
            'relationships' => $relationships,
        ];
    }

    private function countdown(Patient $patient, int $viewerId, PatientPortalRepository $repository): ?string
    {
        if (! $repository->userOwnsPatient($viewerId, (int) $patient->id) || $patient->pending_since === null) {
            return null;
        }

        $expiresAt = $patient->pending_since->copy()->addDays(AutoDeclineStalePendingReportsAccessJob::STALE_AFTER_DAYS);

        if (now()->greaterThanOrEqualTo($expiresAt)) {
            return 'Expired';
        }

        $diffSeconds = (int) now()->diffInSeconds($expiresAt);
        $diffMinutes = (int) ceil($diffSeconds / 60);

        if ($diffMinutes < 60) {
            return $diffMinutes.' minute'.($diffMinutes === 1 ? '' : 's').' remaining to approve';
        }

        $diffHours = (int) ceil($diffSeconds / 3600);

        if ($diffHours < 48) {
            return $diffHours.' hour'.($diffHours === 1 ? '' : 's').' remaining to approve';
        }

        $diffDays = (int) ceil($diffSeconds / 86400);

        return $diffDays.' day'.($diffDays === 1 ? '' : 's').' remaining to approve';
    }
}
