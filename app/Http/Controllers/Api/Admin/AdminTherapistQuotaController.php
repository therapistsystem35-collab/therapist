<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\DTO\RemoveQuotaLimitData;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Repositories\QuotaLimitRepository;
use App\Domains\Therapists\Requests\AdminTherapistRules;
use App\Domains\Therapists\Requests\QuotaLimitRules;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Domains\Therapists\Services\TherapistQuotaLimitService;
use App\Http\Controllers\Api\Admin\Support\AdminTherapistLocator;
use App\Http\Data\Admin\Therapists\TherapistQuotaData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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

        $validated = $request->validate(AdminTherapistRules::quotaPage());
        $rows = $limits->paginateForTherapist((int) $profile->user_id, 10, (int) ($validated['page'] ?? 1));

        return new JsonResponse(['data' => TherapistQuotaData::forDetail($detail, $rows)]);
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
        $data = validator($request->all(), QuotaLimitRules::rules($type, ''), QuotaLimitRules::messages(''))->validate();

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

        return MutationResultResource::of(['added' => true], 201);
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

        return MutationResultResource::of(['removed' => true]);
    }
}
