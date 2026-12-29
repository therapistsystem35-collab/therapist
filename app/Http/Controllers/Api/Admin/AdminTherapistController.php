<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Core\Support\BlankToNull;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Exports\Actions\RequestTherapistExportAction;
use App\Domains\Exports\Exceptions\TherapistExportAlreadyInProgressException;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Services\TherapistExportStatusService;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Exceptions\FreeTrialAlreadyUsedException;
use App\Domains\Subscriptions\Exceptions\PlanTermsException;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Support\SelectedPlanTermsResolver;
use App\Domains\Subscriptions\Support\SubscriptionPlanState;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\ResendTherapistActivationAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\DTO\TherapistAdminDetailData;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Requests\AdminTherapistRules;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Domains\Therapists\Services\TherapistService;
use App\Domains\Therapists\Support\TherapistDuplicateAccount;
use App\Domains\Therapists\Support\TherapistValidationRules;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Controllers\Api\Admin\Support\AdminTherapistLocator;
use App\Http\Data\Admin\Therapists\AdminTherapistDetailData;
use App\Http\Data\Admin\Therapists\TherapistExportStatusViewData;
use App\Http\Data\Admin\Therapists\TherapistFormOptionsData;
use App\Http\Data\Admin\Therapists\TherapistRowData;
use App\Http\Data\Shared\PhoneCountryData;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Admin therapist directory and profile.
 */
final class AdminTherapistController
{
    public function index(
        Request $request,
        TherapistService $therapists,
        SubscriptionPlanRepository $plans,
        AdminTherapistLocator $locator,
    ): JsonResponse {
        Gate::authorize('viewAny', TherapistProfile::class);

        $validated = $request->validate(AdminTherapistRules::list());

        $status = (string) ($validated['status'] ?? 'all');
        $ending = (string) ($validated['ending_within'] ?? 'all');
        $planId = isset($validated['plan_id']) && $validated['plan_id'] !== ''
            ? $locator->planId($validated['plan_id'])
            : null;

        $page = $therapists->getFilteredTherapists(new FilterTherapistsDTO(
            search: BlankToNull::string($validated['search'] ?? null),
            status: $status === 'all' ? null : $status,
            planId: $planId,
            endingWithin: $ending === 'all' ? null : $ending,
            planState: in_array($validated['plan_state'] ?? null, SubscriptionPlanState::FILTERABLE, true) ? $validated['plan_state'] : null,
        ), (int) ($validated['page'] ?? 1));

        $rows = collect($page->items())->filter(static fn (TherapistProfile $profile): bool => $profile->user !== null)->values();

        return new JsonResponse([
            'data' => $rows->map(static fn (TherapistProfile $profile): TherapistRowData => TherapistRowData::forProfile($profile))->all(),
            'meta' => NumberedPageMeta::of($page),
            'stats' => $therapists->stats(),
            'plans' => TherapistFormOptionsData::filterOptions($plans->listAll(isActive: true)),
            'phone_countries' => PhoneCountryData::options(),
        ]);
    }

    public function options(
        SubscriptionPlanRepository $plans,
        DiscountSubscriptionPlanRepository $discounts,
    ): JsonResponse {
        Gate::authorize('create', TherapistProfile::class);

        $rows = $plans->listAll(isActive: true);
        $discountByPlan = $discounts->findActiveForPlanIds($rows->map(fn ($plan): int => (int) $plan->id)->all());

        return new JsonResponse(['data' => TherapistFormOptionsData::forPlans($rows, $discountByPlan)]);
    }

    public function store(
        Request $request,
        AdminTherapistLocator $locator,
        SubscriptionPlanRepository $plans,
        CreateTherapistAction $action,
        SelectedPlanTermsResolver $terms,
    ): JsonResponse {
        Gate::authorize('create', TherapistProfile::class);

        $payload = $request->all();
        $payload['plan_id'] = isset($payload['plan_id']) ? $locator->planId($payload['plan_id']) : null;
        $payload['email'] = trim((string) ($payload['email'] ?? ''));
        $payload['date_of_birth'] = trim((string) ($payload['date_of_birth'] ?? ''));
        $payload['type'] = trim((string) ($payload['type'] ?? ''));
        $payload['phone'] = app(PhoneE164Normalizer::class)->format((string) ($payload['phone'] ?? '')) ?? '';

        if (($payload['custom_discount_percent'] ?? '') === '') {
            $payload['custom_discount_percent'] = null;
        }

        $data = validator($payload, TherapistValidationRules::createRules(), TherapistValidationRules::messages())->validate();
        $plan = $plans->find((int) $data['plan_id']);

        if ($plan === null || ! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan_id' => $plan === null ? 'Selected plan is invalid.' : 'The selected subscription plan is not active.',
            ]);
        }

        try {
            $data = $terms->apply($plan, $data);
        } catch (PlanTermsException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
        }

        try {
            $profile = $action->execute(CreateTherapistDTO::fromArray($data));
        } catch (UniqueConstraintViolationException $exception) {
            $duplicate = TherapistDuplicateAccount::from($exception);
            throw ValidationException::withMessages([$duplicate['field'] => $duplicate['message']]);
        } catch (InvalidTherapistDataException $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        }

        return MutationResultResource::created((int) $profile->id);
    }

    public function show(
        string $therapist,
        AdminTherapistLocator $locator,
        TherapistAdminDetailService $details,
        TherapistExportStatusService $exports,
        StorageService $storage,
    ): JsonResponse {
        $profile = $locator->profile($therapist);
        Gate::authorize('view', $profile);
        $detail = $details->execute((int) $profile->id);
        abort_if($detail === null, 404);

        return $this->detailResponse($detail, $exports, $storage);
    }

    public function update(
        Request $request,
        string $therapist,
        AdminTherapistLocator $locator,
        TherapistAdminDetailService $details,
        UpdateTherapistAction $action,
        AdminResetUserPasswordAction $passwords,
    ): JsonResponse {
        $profile = $locator->profile($therapist);
        Gate::authorize('update', $profile);

        $payload = $request->all();
        $payload['phone'] = app(PhoneE164Normalizer::class)->format((string) ($payload['phone'] ?? '')) ?? '';
        $data = validator($payload, TherapistValidationRules::editRules((int) $profile->user_id), TherapistValidationRules::messages())->validate();

        try {
            $action->execute((int) $profile->id, UpdateTherapistDTO::fromArray($data));
        } catch (FreeTrialAlreadyUsedException $exception) {
            throw ValidationException::withMessages(['plan_id' => $exception->getMessage()]);
        } catch (InvalidTherapistDataException $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        } catch (UniqueConstraintViolationException $exception) {
            $duplicate = TherapistDuplicateAccount::from($exception);
            throw ValidationException::withMessages([$duplicate['field'] => $duplicate['message']]);
        }

        $password = trim((string) ($data['password'] ?? ''));

        if ($password !== '') {
            $user = User::query()->findOrFail((int) $profile->user_id);
            $passwords->execute($user, $password);
        }

        $detail = $details->execute((int) $profile->id);
        abort_if($detail === null, 404);

        return $this->detailResponse($detail, app(TherapistExportStatusService::class), app(StorageService::class));
    }

    public function active(Request $request, string $therapist, AdminTherapistLocator $locator, TherapistService $therapists): JsonResponse
    {
        $profile = $locator->profile($therapist);
        Gate::authorize('update', $profile);
        $validated = $request->validate(AdminTherapistRules::active());
        $therapists->toggleTherapistStatus((int) $profile->id, (bool) $validated['is_active']);

        return MutationResultResource::of(['is_active' => (bool) $validated['is_active']]);
    }

    /** "Can edit patient identity": lets the therapist change filled identity fields of patients only they follow. */
    public function patientIdentityPermission(Request $request, string $therapist, AdminTherapistLocator $locator, TherapistService $therapists): JsonResponse
    {
        $profile = $locator->profile($therapist);
        Gate::authorize('update', $profile);
        $validated = $request->validate(AdminTherapistRules::patientIdentityPermission());
        $enabled = $therapists->setPatientIdentityPermission((int) $profile->id, (bool) $validated['can_edit_patient_identity'], (int) $request->user()?->id);

        return MutationResultResource::of(['can_edit_patient_identity' => $enabled]);
    }

    public function destroy(string $therapist, AdminTherapistLocator $locator, TherapistService $therapists): JsonResponse
    {
        $profile = $locator->profile($therapist);
        Gate::authorize('delete', $profile);

        try {
            $therapists->deleteTherapist((int) $profile->id);
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages(['therapist' => $exception->getMessage()]);
        }

        return MutationResultResource::deleted();
    }

    public function resend(string $therapist, AdminTherapistLocator $locator, TherapistAdminDetailService $details, ResendTherapistActivationAction $action): JsonResponse
    {
        $profile = $locator->profile($therapist);
        $detail = $details->execute((int) $profile->id);
        abort_if($detail === null, 404);
        if (! $detail->canResendActivationLink) {
            throw ValidationException::withMessages(['activation' => 'This therapist cannot receive an activation link.']);
        }
        Gate::authorize('create', AccountActivationToken::class);

        try {
            $sent = $action->execute(new ResendTherapistActivationData(
                therapistId: (int) $profile->id,
                actorUserId: (int) auth()->id(),
            ));
        } catch (ActivationRateLimitException) {
            throw ValidationException::withMessages([
                'activation' => 'Activation link already sent recently. Please wait before resending.',
            ]);
        } catch (MessageDeliveryException) {
            throw ValidationException::withMessages([
                'activation' => 'Could not send activation link. WhatsApp delivery failed — please try again later.',
            ]);
        }

        if (! $sent) {
            throw ValidationException::withMessages(['activation' => 'This therapist has already activated their account.']);
        }

        return MutationResultResource::of(['queued' => true]);
    }

    public function export(string $therapist, AdminTherapistLocator $locator, TherapistAdminDetailService $details, RequestTherapistExportAction $action, TherapistExportStatusService $status): JsonResponse
    {
        $profile = $locator->profile($therapist);
        $detail = $details->execute((int) $profile->id);
        abort_if($detail === null, 404);
        Gate::authorize('create', TherapistExportRequest::class);

        try {
            $action->execute($detail->therapistUserId, (int) auth()->id());
        } catch (TherapistExportAlreadyInProgressException $exception) {
            return new JsonResponse([
                'data' => TherapistExportStatusViewData::forStatus($status->execute($detail->therapistUserId)),
                'message' => $exception->getMessage(),
            ], 409);
        } catch (Throwable) {
            throw ValidationException::withMessages(['export' => 'Could not start the export. Please try again.']);
        }

        return new JsonResponse(['data' => TherapistExportStatusViewData::forStatus($status->execute($detail->therapistUserId))], 202);
    }

    private function detailResponse(TherapistAdminDetailData $detail, TherapistExportStatusService $exports, StorageService $storage): JsonResponse
    {
        return new JsonResponse(['data' => AdminTherapistDetailData::forDetail(
            $detail,
            $exports->execute($detail->therapistUserId),
            $storage->getStats($detail->therapistProfileId),
        )]);
    }
}
