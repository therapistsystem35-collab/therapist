<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionWithOptionalExtraDaysAction;
use App\Domains\Subscriptions\Actions\GrantReferralGiftToTherapistAction;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionWithOptionalExtraDaysData;
use App\Domains\Subscriptions\DTO\GrantReferralGiftData;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Repositories\AddValidityDayRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Subscriptions\Support\SubscriptionTableRowFormatter;
use App\Domains\Subscriptions\Support\ValidityDayRowFormatter;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Http\Controllers\Api\Admin\Support\AdminTherapistLocator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AdminTherapistSubscriptionController
{
    public function index(
        Request $request,
        string $therapist,
        AdminTherapistLocator $locator,
        TherapistAdminDetailService $details,
        SubscriptionRepository $subscriptions,
        AddValidityDayRepository $validityDays,
    ): JsonResponse {
        $profile = $locator->profile($therapist);
        Gate::authorize('view', $profile);
        $detail = $details->execute((int) $profile->id);
        abort_if($detail === null, 404);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'validity_page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'status' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);

        $history = $subscriptions->paginateForTherapist((int) $profile->user_id, [
            'search' => (string) ($validated['search'] ?? ''),
            'status' => (string) ($validated['status'] ?? 'all'),
        ], 10, (int) ($validated['page'] ?? 1));

        $days = $validityDays->paginateForTherapist((int) $profile->user_id, 10, (int) ($validated['validity_page'] ?? 1));

        return response()->json([
            'data' => [
                'plan' => $detail->subscriptionPlan,
                'status' => $detail->subscriptionStatus,
                'renewal_date' => $detail->renewalDate,
                'ends_at' => $detail->subscriptionEndsAt,
                'ends_at_human' => $detail->subscriptionEndsAtHuman,
                'days_remaining' => $detail->subscriptionDaysRemaining,
                'ends_state' => $detail->subscriptionEndsState,
                'history' => [
                    'data' => collect($history->items())->map(fn ($row): array => $this->publicRow(SubscriptionTableRowFormatter::formatHistoryRow($row)))->all(),
                    'meta' => $this->meta($history),
                ],
                'validity_days' => [
                    'data' => collect($days->items())->map(fn ($row): array => $this->publicRow(ValidityDayRowFormatter::formatRow($row)))->all(),
                    'meta' => $this->meta($days),
                ],
            ],
        ]);
    }

    public function store(
        Request $request,
        string $therapist,
        AdminTherapistLocator $locator,
        AssignPlanSubscriptionWithOptionalExtraDaysAction $action,
    ): JsonResponse {
        $profile = $locator->profile($therapist);
        Gate::authorize('assignPlan', $profile);
        Gate::authorize('assignForTherapist', Subscription::class);

        $payload = $request->all();
        $payload['plan_id'] = $locator->planId($payload['plan_id'] ?? null);
        foreach (['extra_days', 'extra_days_notes', 'custom_discount_percent'] as $key) {
            if (($payload[$key] ?? '') === '') {
                $payload[$key] = null;
            }
        }

        $data = $locator->validatePrefixed('planSubscriptionData', $payload, $this->planRules(), $this->planMessages());
        $result = $action->execute(new AssignPlanSubscriptionWithOptionalExtraDaysData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $profile->user_id,
            formData: $data,
        ));

        if (! $result->succeeded) {
            throw ValidationException::withMessages(['plan_id' => $result->errorMessage ?? 'Could not assign the subscription.']);
        }

        return response()->json([
            'data' => ['assigned' => true, 'extra_days_failed' => $result->extraDaysFailed],
        ]);
    }

    public function days(
        Request $request,
        string $therapist,
        AdminTherapistLocator $locator,
        TherapistSubscriptionAssignmentService $assignments,
    ): JsonResponse {
        $profile = $locator->profile($therapist);
        Gate::authorize('assignPlan', $profile);
        Gate::authorize('assignForTherapist', Subscription::class);

        $data = $locator->validatePrefixed('manualDaysData', $request->all(), [
            'manualDaysData.days' => ['required', 'integer', 'min:1', 'max:1000'],
            'manualDaysData.notes' => ['nullable', 'string', 'max:500'],
        ], [
            'manualDaysData.days.required' => 'Enter the number of days to add.',
            'manualDaysData.days.integer' => 'Days must be a whole number.',
            'manualDaysData.days.min' => 'Add at least 1 day.',
            'manualDaysData.days.max' => 'Days cannot exceed 1000.',
            'manualDaysData.notes.max' => 'Notes must not exceed 500 characters.',
        ]);

        try {
            $assignments->assignManualDays(new AssignManualDaysSubscriptionData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $profile->user_id,
                days: (int) $data['days'],
                notes: trim((string) ($data['notes'] ?? '')) !== '' ? trim((string) $data['notes']) : null,
                source: AddValidityDaySource::Manual,
            ));
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages(['days' => $exception->getMessage()]);
        }

        return response()->json(['data' => ['added' => true]]);
    }

    public function referral(
        Request $request,
        string $therapist,
        AdminTherapistLocator $locator,
        GrantReferralGiftToTherapistAction $action,
    ): JsonResponse {
        $profile = $locator->profile($therapist);
        Gate::authorize('assignPlan', $profile);
        Gate::authorize('assignForTherapist', Subscription::class);

        $data = $locator->validatePrefixed('referralGiftData', $request->all(), [
            'referralGiftData.notes' => ['nullable', 'string', 'max:500'],
        ], [
            'referralGiftData.notes.max' => 'Notes must not exceed 500 characters.',
        ]);

        try {
            $action->execute(new GrantReferralGiftData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $profile->user_id,
                adminUserId: (int) auth()->id(),
                notes: trim((string) ($data['notes'] ?? '')) !== '' ? trim((string) $data['notes']) : null,
            ));
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages(['notes' => $exception->getMessage()]);
        }

        return response()->json(['data' => ['sent' => true]]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function publicRow(array $row): array
    {
        if (isset($row['id'])) {
            $row['id'] = EncryptedId::encode((int) $row['id']);
        }

        unset($row['sort_at']);

        return $row;
    }

    /**
     * @return array{total: int, per_page: int, current_page: int, last_page: int}
     */
    private function meta(\Illuminate\Contracts\Pagination\LengthAwarePaginator $page): array
    {
        return [
            'total' => $page->total(),
            'per_page' => $page->perPage(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function planRules(): array
    {
        return [
            'planSubscriptionData.plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'planSubscriptionData.duration_months' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                $raw = (string) $value;

                if (preg_match('/^d:([1-9]\d{0,3})$/', $raw, $matches) === 1) {
                    $days = (int) $matches[1];

                    if ($days < 1 || $days > 1000) {
                        $fail('Invalid duration selected.');
                    }

                    return;
                }

                if (preg_match('/^c:(\d{1,2})$/', $raw, $matches) === 1) {
                    if (! SubscriptionPlanPricing::isValidCustomMonths((int) $matches[1])) {
                        $fail('Custom duration must be between 1 and 12 months.');
                    }

                    return;
                }

                if (! in_array($raw, ['1', '12'], true)) {
                    $fail('Invalid duration selected.');
                }
            }],
            'planSubscriptionData.custom_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'planSubscriptionData.include_discount' => ['nullable', 'in:0,1'],
            'planSubscriptionData.extra_days' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'planSubscriptionData.extra_days_notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function planMessages(): array
    {
        return [
            'planSubscriptionData.plan_id.required' => 'Please select a subscription plan.',
            'planSubscriptionData.plan_id.exists' => 'Selected plan is invalid.',
            'planSubscriptionData.duration_months.required' => 'Please select a subscription duration.',
            'planSubscriptionData.extra_days.min' => 'Extra days must be at least 1.',
            'planSubscriptionData.extra_days.max' => 'Extra days cannot exceed 1000.',
            'planSubscriptionData.extra_days_notes.max' => 'Notes must not exceed 500 characters.',
            'planSubscriptionData.custom_discount_percent.max' => 'Custom discount cannot exceed 100 percent.',
        ];
    }
}
