<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\DTO\RemoveQuotaLimitData;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Repositories\QuotaLimitRepository;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Domains\Therapists\Services\TherapistQuotaLimitService;
use App\Domains\Therapists\Support\QuotaLimitRowFormatter;
use App\Http\Controllers\Api\Admin\Support\AdminTherapistLocator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AdminTherapistQuotaController
{
    public function index(
        Request $request,
        string $therapist,
        AdminTherapistLocator $locator,
        TherapistAdminDetailService $details,
        QuotaLimitRepository $limits,
    ): JsonResponse {
        $profile = $locator->profile($therapist);
        Gate::authorize('view', $profile);
        $detail = $details->execute((int) $profile->id);
        abort_if($detail === null, 404);

        $page = max(1, (int) $request->integer('page', 1));
        $rows = $limits->paginateForTherapist((int) $profile->user_id, 10, $page);

        return response()->json([
            'data' => [
                'total_patients' => $detail->totalPatients,
                'max_patients' => $detail->maxPatients,
                'plan_max_patients' => $detail->planMaxPatients,
                'plan_max_patients_unlimited' => $detail->planMaxPatientsUnlimited,
                'extra_patients' => $detail->extraPatients,
                'patient_limit_breakdown' => $detail->patientLimitBreakdown,
                'limits' => [
                    'data' => collect($rows->items())->map(static function (QuotaLimit $limit): array {
                        $row = QuotaLimitRowFormatter::formatRow($limit);
                        $row['id'] = EncryptedId::encode((int) $row['id']);

                        return $row;
                    })->all(),
                    'meta' => [
                        'total' => $rows->total(),
                        'per_page' => $rows->perPage(),
                        'current_page' => $rows->currentPage(),
                        'last_page' => $rows->lastPage(),
                    ],
                ],
            ],
        ]);
    }

    public function store(
        Request $request,
        string $therapist,
        AdminTherapistLocator $locator,
        TherapistQuotaLimitService $limits,
    ): JsonResponse {
        $profile = $locator->profile($therapist);
        Gate::authorize('create', QuotaLimit::class);

        $type = (string) $request->input('type', 'patients');
        $data = $locator->validatePrefixed('quotaLimitData', $request->all(), [
            'quotaLimitData.type' => ['required', 'string', Rule::in(array_map(static fn (QuotaLimitType $case): string => $case->value, QuotaLimitType::cases()))],
            'quotaLimitData.nb' => ['required', 'integer', 'min:1', $type === QuotaLimitType::Storage->value ? 'max:102400' : 'max:1000'],
            'quotaLimitData.note' => ['nullable', 'string', 'max:500'],
        ], [
            'quotaLimitData.type.required' => 'Select a quota type.',
            'quotaLimitData.type.in' => 'Invalid quota type selected.',
            'quotaLimitData.nb.required' => 'Enter the amount to add.',
            'quotaLimitData.nb.integer' => 'Amount must be a whole number.',
            'quotaLimitData.nb.min' => 'Add at least 1.',
            'quotaLimitData.nb.max' => 'Amount exceeds the allowed maximum for this type.',
            'quotaLimitData.note.max' => 'Note must not exceed 500 characters.',
        ]);

        $limitType = QuotaLimitType::from((string) $data['type']);

        try {
            $limits->addLimit(new AddQuotaLimitData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $profile->user_id,
                type: $limitType,
                nb: (int) $data['nb'],
                note: trim((string) ($data['note'] ?? '')) !== '' ? trim((string) $data['note']) : null,
            ));
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages(['nb' => $exception->getMessage()]);
        }

        return response()->json(['data' => ['added' => true]], 201);
    }

    public function destroy(
        string $therapist,
        string $limit,
        AdminTherapistLocator $locator,
        QuotaLimitRepository $limits,
        TherapistQuotaLimitService $service,
    ): JsonResponse {
        $profile = $locator->profile($therapist);
        $record = $limits->findOwnedByTherapist(EncryptedId::decode($limit), (int) $profile->user_id);
        abort_if($record === null, 404);
        Gate::authorize('delete', $record);

        try {
            $service->removeLimit(new RemoveQuotaLimitData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $profile->user_id,
                quotaLimitId: (int) $record->id,
            ));
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages(['limit' => $exception->getMessage()]);
        }

        return response()->json(['data' => ['removed' => true]]);
    }
}
