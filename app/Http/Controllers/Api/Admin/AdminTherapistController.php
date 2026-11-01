<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Core\Support\EncryptedId;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Exports\Actions\RequestTherapistExportAction;
use App\Domains\Exports\Exceptions\TherapistExportAlreadyInProgressException;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Services\TherapistExportStatusService;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Enums\SubscriptionPlan as SubscriptionPlanName;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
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
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Domains\Therapists\Services\TherapistService;
use App\Domains\Therapists\Support\TherapistValidationRules;
use App\Domains\Users\Models\User;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Http\Controllers\Api\Admin\Support\AdminTherapistLocator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Admin therapist directory and profile (Filament Therapist/Therapists + TherapistDetails).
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

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'status' => ['sometimes', 'string', 'in:all,active,suspended'],
            'plan_id' => ['sometimes', 'nullable', 'string'],
            'ending_within' => ['sometimes', 'string', 'in:all,today,week,month'],
        ]);

        $status = (string) ($validated['status'] ?? 'all');
        $ending = (string) ($validated['ending_within'] ?? 'all');
        $planId = isset($validated['plan_id']) && $validated['plan_id'] !== ''
            ? $locator->planId($validated['plan_id'])
            : null;

        $page = $therapists->getFilteredTherapists(new FilterTherapistsDTO(
            search: $this->search($validated['search'] ?? null),
            status: in_array($status, ['active', 'suspended'], true) ? $status : null,
            planId: $planId,
            endingWithin: in_array($ending, ['today', 'week', 'month'], true) ? $ending : null,
        ), (int) ($validated['page'] ?? 1));

        $phones = app(PhoneDisplayFormatter::class);

        return response()->json([
            'data' => collect($page->items())->map(function (TherapistProfile $profile) use ($phones): ?array {
                $user = $profile->user;

                if ($user === null) {
                    return null;
                }

                $subscription = $user->subscriptions->first();
                $active = $profile->subscription_ends_at === null || $profile->subscription_ends_at->isFuture();

                return [
                    'id' => EncryptedId::encode((int) $profile->id),
                    'name' => $user->fullName(),
                    'initials' => $user->initials(),
                    'type' => $profile->type instanceof \BackedEnum ? $profile->type->value : (string) $profile->type,
                    'phone_display' => $phones->format($user->phone, ''),
                    'email' => (string) ($user->email ?? ''),
                    'subscription' => $subscription === null
                        ? ['label' => 'None', 'variant' => 'neutral']
                        : [
                            'label' => $subscription->plan?->name
                                ? ucfirst((string) $subscription->plan->name)
                                : ($active ? 'Active' : 'Expired'),
                            'variant' => $active ? 'success' : 'danger',
                        ],
                    'is_active' => (bool) $user->is_active,
                ];
            })->filter()->values()->all(),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
            'stats' => $therapists->stats(),
            'plans' => $this->planOptions($plans),
            'phone_countries' => PhoneCountryHelper::options(),
        ]);
    }

    public function options(
        SubscriptionPlanRepository $plans,
        DiscountSubscriptionPlanRepository $discounts,
    ): JsonResponse {
        Gate::authorize('create', TherapistProfile::class);

        $rows = $plans->listAll(isActive: true);
        $discountByPlan = $discounts->findActiveForPlanIds($rows->map(fn ($plan): int => (int) $plan->id)->all());

        return response()->json([
            'data' => [
                'plans' => $rows->map(function (SubscriptionPlan $plan) use ($discountByPlan): array {
                    $discount = $discountByPlan[(int) $plan->id] ?? null;
                    $discountPayload = null;

                    if ($discount !== null) {
                        $isPercentage = $discount->discount_type === DiscountType::Percentage;
                        $value = (float) $discount->discount_value;
                        $valueLabel = $isPercentage
                            ? rtrim(rtrim(number_format($value, 2), '0'), '.').'%'
                            : '$'.(($value === floor($value)) ? number_format($value, 0) : number_format($value, 2));
                        $durations = [];

                        foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
                            if (SubscriptionPlanPricing::discountAppliesToPeriod($discount, $months)) {
                                $durations[] = $months;
                            }
                        }

                        $discountPayload = [
                            'type' => $isPercentage ? 'percentage' : 'fixed',
                            'value' => $value,
                            'label' => $valueLabel.' off',
                            'desc' => $valueLabel.' off'.($discount->expiry_date !== null ? ' · valid until '.$discount->expiry_date->format('Y-m-d') : ''),
                            'durations' => $durations,
                        ];
                    }

                    $monthDurations = [];

                    if ($plan->has_1_month) {
                        $monthDurations[] = 1;
                    }
                    if ($plan->has_12_month) {
                        $monthDurations[] = 12;
                    }

                    return [
                        'id' => EncryptedId::encode((int) $plan->id),
                        'name' => SubscriptionPlanName::tryFrom((string) $plan->name)?->label() ?? ucfirst((string) $plan->name),
                        'price' => (float) $plan->price,
                        'durations' => $monthDurations,
                        'duration_days' => $plan->duration_days !== null && (int) $plan->duration_days > 0 ? (int) $plan->duration_days : null,
                        'allows_custom' => SubscriptionPlanPricing::supportsCustomTerms($plan),
                        'discount' => $discountPayload,
                    ];
                })->values()->all(),
                'phone_countries' => PhoneCountryHelper::options(),
            ],
        ]);
    }

    public function store(
        Request $request,
        AdminTherapistLocator $locator,
        SubscriptionPlanRepository $plans,
        DiscountSubscriptionPlanRepository $discounts,
        CreateTherapistAction $action,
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

        $data = $locator->validatePrefixed('createData', $payload, TherapistValidationRules::createRules(), TherapistValidationRules::createMessages());
        $plan = $plans->find((int) $data['plan_id']);

        if ($plan === null || ! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan_id' => $plan === null ? 'Selected plan is invalid.' : 'The selected subscription plan is not active.',
            ]);
        }

        $this->assertDuration($plan, (string) ($data['duration_months'] ?? ''), $data['custom_discount_percent'] ?? null);
        $data['discount_id'] = $this->discountId($discounts, $plan, $data);

        try {
            $profile = $action->execute(CreateTherapistDTO::fromArray($data));
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages($this->duplicate($exception));
        } catch (InvalidTherapistDataException $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        }

        return response()->json([
            'data' => ['id' => EncryptedId::encode((int) $profile->id)],
        ], 201);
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

        return response()->json([
            'data' => $this->detailPayload($detail, $exports, $storage),
        ]);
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
        $data = $locator->validatePrefixed(
            'editData',
            $payload,
            TherapistValidationRules::editRules((int) $profile->user_id),
            TherapistValidationRules::editMessages(),
        );

        try {
            $action->execute((int) $profile->id, UpdateTherapistDTO::fromArray($data));
        } catch (InvalidTherapistDataException $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages($this->duplicate($exception));
        }

        $password = trim((string) ($data['password'] ?? ''));

        if ($password !== '') {
            $user = User::query()->findOrFail((int) $profile->user_id);
            $passwords->execute($user, $password);
        }

        $detail = $details->execute((int) $profile->id);
        abort_if($detail === null, 404);

        return response()->json(['data' => $this->detailPayload($detail, app(TherapistExportStatusService::class), app(StorageService::class))]);
    }

    public function active(Request $request, string $therapist, AdminTherapistLocator $locator, TherapistService $therapists): JsonResponse
    {
        $profile = $locator->profile($therapist);
        Gate::authorize('update', $profile);
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $therapists->toggleTherapistStatus((int) $profile->id, (bool) $validated['is_active']);

        return response()->json(['data' => ['is_active' => (bool) $validated['is_active']]]);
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

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function resend(string $therapist, AdminTherapistLocator $locator, TherapistAdminDetailService $details, ResendTherapistActivationAction $action): JsonResponse
    {
        $profile = $locator->profile($therapist);
        $detail = $details->execute((int) $profile->id);
        abort_if($detail === null, 404);
        abort_unless($detail->canResendActivationLink, 422, 'This therapist cannot receive an activation link.');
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
        }

        if (! $sent) {
            throw ValidationException::withMessages(['activation' => 'This therapist has already activated their account.']);
        }

        return response()->json(['data' => ['queued' => true]]);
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
            return response()->json([
                'message' => $exception->getMessage(),
                'data' => $this->exportPayload($status, $detail->therapistUserId),
            ], 409);
        } catch (Throwable) {
            throw ValidationException::withMessages(['export' => 'Could not start the export. Please try again.']);
        }

        return response()->json(['data' => $this->exportPayload($status, $detail->therapistUserId)], 202);
    }

    public function exportStatus(string $therapist, AdminTherapistLocator $locator, TherapistExportStatusService $status): JsonResponse
    {
        $profile = $locator->profile($therapist);
        Gate::authorize('view', $profile);

        return response()->json(['data' => $this->exportPayload($status, (int) $profile->user_id)]);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function planOptions(SubscriptionPlanRepository $plans): array
    {
        return $plans->listAll(isActive: true)->map(static fn (SubscriptionPlan $plan): array => [
            'id' => EncryptedId::encode((int) $plan->id),
            'name' => SubscriptionPlanName::tryFrom((string) $plan->name)?->label() ?? ucfirst((string) $plan->name),
        ])->values()->all();
    }

    private function search(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function assertDuration(SubscriptionPlan $plan, string $raw, mixed $customPercent): void
    {
        $allowed = [];

        if ($plan->has_1_month) {
            $allowed[] = 1;
        }
        if ($plan->has_12_month) {
            $allowed[] = 12;
        }

        if (str_starts_with($raw, 'd:')) {
            if ((int) ($plan->duration_days ?? 0) !== (int) substr($raw, 2)) {
                throw ValidationException::withMessages(['duration_months' => 'The selected duration is not available for this plan.']);
            }

            return;
        }

        if (str_starts_with($raw, 'c:')) {
            if (! SubscriptionPlanPricing::supportsCustomTerms($plan)) {
                throw ValidationException::withMessages(['duration_months' => 'Custom terms are not available for this plan.']);
            }

            if (! SubscriptionPlanPricing::isValidCustomPercent(round((float) ($customPercent ?? 0), 2))) {
                throw ValidationException::withMessages(['custom_discount_percent' => 'Custom discount must be between 0 and 100 percent.']);
            }

            return;
        }

        if (! in_array((int) $raw, $allowed, true)) {
            throw ValidationException::withMessages(['duration_months' => 'The selected duration is not available for this plan.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function discountId(DiscountSubscriptionPlanRepository $discounts, SubscriptionPlan $plan, array $data): string
    {
        $raw = (string) ($data['duration_months'] ?? '');

        if (str_starts_with($raw, 'c:') || str_starts_with($raw, 'd:')) {
            return '';
        }

        $include = in_array((string) ($data['include_discount'] ?? '0'), ['1', 'true'], true);

        if (! $include) {
            return '';
        }

        $discount = $discounts->findActiveForPlan((int) $plan->id);

        if ($discount === null) {
            throw ValidationException::withMessages(['include_discount' => 'No active discount is available for this plan.']);
        }

        if (! SubscriptionPlanPricing::discountAppliesToPeriod($discount, (int) $raw)) {
            throw ValidationException::withMessages(['include_discount' => 'The active discount does not apply to the selected duration.']);
        }

        return (string) $discount->id;
    }

    /**
     * @return array<string, string>
     */
    private function duplicate(UniqueConstraintViolationException $exception): array
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'users_phone_unique') || str_contains($message, '(phone)')) {
            return ['phone' => 'This phone number is already registered.'];
        }

        if (str_contains($message, 'email')) {
            return ['email' => 'This email is already registered.'];
        }

        return ['email' => 'A therapist with these account details already exists.'];
    }

    /**
     * @return array<string, mixed>
     */
    private function detailPayload(TherapistAdminDetailData $detail, TherapistExportStatusService $exports, StorageService $storage): array
    {
        $phones = app(PhoneDisplayFormatter::class);

        return [
            'id' => EncryptedId::encode($detail->therapistProfileId),
            'name' => $detail->therapistName,
            'email' => $detail->therapistEmail,
            'initials' => $detail->therapistAvatarInitials,
            'is_active' => $detail->isActive,
            'can_resend_activation' => $detail->canResendActivationLink,
            'has_known_password' => $detail->therapistHasKnownPassword,
            'account_status' => $detail->accountStatus,
            'subscription_plan' => $detail->subscriptionPlan,
            'subscription_status' => $detail->subscriptionStatus,
            'total_patients' => $detail->totalPatients,
            'max_patients' => $detail->maxPatients,
            'plan_max_patients' => $detail->planMaxPatients,
            'plan_max_patients_unlimited' => $detail->planMaxPatientsUnlimited,
            'extra_patients' => $detail->extraPatients,
            'patient_limit_breakdown' => $detail->patientLimitBreakdown,
            'specialty' => $detail->specialty,
            'registration_date' => $detail->registrationDate,
            'last_login_at' => $detail->lastLoginAt,
            'phone' => $detail->phone,
            'phone_display' => $phones->format($detail->phone, '—'),
            'license_nb' => $detail->licenseNb,
            'clinic_address' => $detail->clinicAddress,
            'date_of_birth' => $detail->dateOfBirth,
            'reminder_mode' => $detail->reminderMode,
            'reminder_mode_label' => $detail->reminderModeLabel,
            'reminder_time_label' => $detail->reminderTimeLabel,
            'renewal_date' => $detail->renewalDate,
            'subscription_ends_at' => $detail->subscriptionEndsAt,
            'subscription_ends_at_human' => $detail->subscriptionEndsAtHuman,
            'subscription_days_remaining' => $detail->subscriptionDaysRemaining,
            'subscription_ends_state' => $detail->subscriptionEndsState,
            'edit' => [
                'first_name' => $detail->editData['first_name'],
                'middle_name' => $detail->editData['middle_name'],
                'last_name' => $detail->editData['last_name'],
                'email' => $detail->editData['email'],
                'phone' => $detail->editData['phone'],
                'date_of_birth' => $detail->editData['date_of_birth'],
                'type' => $detail->editData['type'],
                'license_nb' => $detail->editData['license_nb'],
                'clinic_address' => $detail->editData['clinic_address'],
            ],
            'export' => $this->exportPayload($exports, $detail->therapistUserId),
            'storage' => $storage->getStats($detail->therapistProfileId),
            'adjust_storage_quota' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function exportPayload(TherapistExportStatusService $exports, int $therapistUserId): array
    {
        $status = $exports->execute($therapistUserId);

        return [
            'status' => $status->status,
            'progress_percent' => $status->progressPercent,
            'current_step' => $status->currentStep,
            'patients_processed' => $status->patientsProcessed,
            'total_patients' => $status->totalPatients,
            'eta_seconds' => $status->etaSeconds,
        ];
    }
}
