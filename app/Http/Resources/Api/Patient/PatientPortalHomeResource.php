<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Patient;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Actions\AutoDeclineStalePendingReportsAccessAction;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Http\Resources\Api\AuthUserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @property-read array{
 *     user: User,
 *     visible: Collection<int, Patient>,
 *     active_ids: array<int, int>,
 *     injury_counts: array<int, int>,
 *     files_count: int,
 *     notices: Collection<int, array{notice: mixed, patient: Patient}>
 * } $resource
 */
final class PatientPortalHomeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{
         *     user: User,
         *     visible: Collection<int, Patient>,
         *     active_ids: array<int, int>,
         *     injury_counts: array<int, int>,
         *     files_count: int,
         *     notices: Collection<int, array{notice: mixed, patient: Patient}>
         * } $payload
         */
        $payload = $this->resource;
        $viewerId = (int) $payload['user']->id;
        $visible = $payload['visible'];
        $activeIds = $payload['active_ids'];
        $injuryCounts = $payload['injury_counts'];

        $relationships = $visible
            ->filter(static fn (Patient $patient): bool => $patient->reports_access_status !== PatientReportsAccessStatus::Declined)
            ->map(fn (Patient $patient): array => $this->mapRelationship(
                $patient,
                $viewerId,
                $activeIds,
                $injuryCounts,
            ))
            ->values()
            ->all();

        $pending = $visible
            ->filter(static fn (Patient $patient): bool => $patient->reports_access_status === PatientReportsAccessStatus::Pending)
            ->map(fn (Patient $patient): array => $this->mapRelationship(
                $patient,
                $viewerId,
                $activeIds,
                $injuryCounts,
            ))
            ->values()
            ->all();

        $wardPatients = $visible->filter(
            static fn (Patient $patient): bool => (int) $patient->user_id !== $viewerId,
        );

        return [
            'user' => AuthUserResource::make($payload['user'])->resolve(),
            'stats' => [
                'therapists' => $visible->count(),
                'active_care' => count($activeIds),
                'files' => $payload['files_count'],
            ],
            'guardian' => [
                'viewing_as_guardian' => $wardPatients->isNotEmpty(),
                'ward_first_name' => $wardPatients->first()?->user?->first_name,
            ],
            'pending_access' => $pending,
            'relationships' => $relationships,
            'care_team_notices' => $payload['notices']->map(static function (array $item): array {
                $notice = $item['notice'];
                $patient = $item['patient'];

                return [
                    'patient_id' => EncryptedId::encode((int) $patient->id),
                    'title' => (string) ($notice->title ?? ''),
                    'message' => (string) ($notice->message ?? ''),
                ];
            })->values()->all(),
        ];
    }

    /**
     * @param  array<int, int>  $activeIds
     * @param  array<int, int>  $injuryCounts
     * @return array<string, mixed>
     */
    private function mapRelationship(
        Patient $patient,
        int $viewerId,
        array $activeIds,
        array $injuryCounts,
    ): array {
        $therapist = $patient->therapist;
        $name = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));
        $status = $patient->reports_access_status instanceof PatientReportsAccessStatus
            ? $patient->reports_access_status->value
            : (string) $patient->reports_access_status;

        return [
            'id' => EncryptedId::encode((int) $patient->id),
            'reports_access_status' => $status,
            'is_active_care' => in_array((int) $patient->id, $activeIds, true),
            'injury_count' => (int) ($injuryCounts[(int) $patient->id] ?? 0),
            'is_ward' => (int) $patient->user_id !== $viewerId,
            'pending_countdown' => $this->pendingCountdown($patient),
            'therapist' => [
                'name' => $name !== '' ? $name : 'Therapist',
                'type' => $patient->therapist?->therapistProfile?->type?->value
                    ?? $patient->therapist?->therapistProfile?->type
                    ?? null,
            ],
        ];
    }

    private function pendingCountdown(Patient $patient): ?string
    {
        if ($patient->reports_access_status !== PatientReportsAccessStatus::Pending) {
            return null;
        }

        if ($patient->pending_since === null) {
            return null;
        }

        $expiresAt = $patient->pending_since->copy()
            ->addDays(AutoDeclineStalePendingReportsAccessAction::STALE_AFTER_DAYS);
        $now = now();

        if ($now->greaterThanOrEqualTo($expiresAt)) {
            return 'Expired';
        }

        $diffSeconds = (int) $now->diffInSeconds($expiresAt);
        $diffMinutes = (int) ceil($diffSeconds / 60);

        if ($diffMinutes < 60) {
            return "{$diffMinutes} minute".($diffMinutes === 1 ? '' : 's').' remaining to approve';
        }

        $diffHours = (int) ceil($diffSeconds / 3600);

        if ($diffHours < 48) {
            return "{$diffHours} hour".($diffHours === 1 ? '' : 's').' remaining to approve';
        }

        $diffDays = (int) ceil($diffSeconds / 86400);

        return "{$diffDays} day".($diffDays === 1 ? '' : 's').' remaining to approve';
    }
}
