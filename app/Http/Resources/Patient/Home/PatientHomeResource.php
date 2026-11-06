<?php

declare(strict_types=1);

namespace App\Http\Resources\Patient\Home;

use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\DTO\PatientHomeData;
use App\Domains\PatientPortal\Support\ReportsAccessCountdown;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * The patient home ("Your treatment"): the guardian banner, care team notices, the stats and one card per
 * therapist relationship (declined ones left out, active care first). `canBook` shows "Book an appointment".
 *
 * @property PatientHomeData $resource
 */
final class PatientHomeResource extends JsonResource
{
    public function __construct(
        PatientHomeData $home,
        private readonly User $viewer,
        private readonly bool $canBook,
        private readonly PhoneDisplayFormatter $phones,
    ) {
        parent::__construct($home);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $home = $this->resource;
        $viewerId = (int) $this->viewer->id;
        $ward = $home->visible->first(static fn (Patient $patient): bool => (int) $patient->user_id !== $viewerId);
        $firstName = trim((string) ($ward?->user?->first_name ?? ''));

        return [
            'guardian' => $firstName !== '' ? ['firstName' => $firstName] : null,
            'notices' => $home->notices->map(static fn (array $item): array => [
                'patientId' => EncryptedId::encode((int) $item['patient']->id),
                'title' => (string) $item['notice']->title,
                'message' => (string) ($item['notice']->message ?? ''),
            ])->all(),
            'canBook' => $this->canBook,
            'stats' => [
                'therapists' => $home->visible->count(),
                'active' => count($home->activeIds),
                'files' => $home->files,
            ],
            'relationships' => $home->visible
                ->filter(static fn (Patient $patient): bool => $patient->reports_access_status !== PatientReportsAccessStatus::Declined)
                ->sortByDesc(static fn (Patient $patient): bool => in_array((int) $patient->id, $home->activeIds, true))
                ->values()
                ->map(fn (Patient $patient): array => $this->relationship($patient))
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function relationship(Patient $patient): array
    {
        $home = $this->resource;
        $therapist = $patient->therapist;
        $name = trim(collect([$therapist?->first_name, $therapist?->last_name])->filter()->implode(' '));
        $countdown = $home->countdowns[(int) $patient->id] ?? null;

        return [
            'encryptedId' => EncryptedId::encode((int) $patient->id),
            'status' => $patient->reports_access_status->value,
            'therapist' => [
                'name' => $name !== '' ? Str::title($name) : 'Your therapist',
                'type' => $therapist?->therapistProfile?->type?->value,
                'phone' => $therapist?->phone,
                'phoneDisplay' => $this->phones->format($therapist?->phone),
                'email' => $therapist?->email,
            ],
            'isActive' => in_array((int) $patient->id, $home->activeIds, true),
            'caseCount' => (int) ($home->caseCounts[(int) $patient->id] ?? 0),
            'countdown' => $countdown,
            'expired' => $countdown === ReportsAccessCountdown::EXPIRED,
        ];
    }
}
