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
use App\Domains\Subscriptions\Requests\SubscriptionAssignmentRules;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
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

        $data = validator($payload, SubscriptionAssignmentRules::plan(''), SubscriptionAssignmentRules::planMessages(''))->validate();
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

        $data = validator($request->all(), SubscriptionAssignmentRules::manualDays(''), SubscriptionAssignmentRules::manualDaysMessages(''))->validate();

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

        $data = validator($request->all(), SubscriptionAssignmentRules::referralNotes(''), SubscriptionAssignmentRules::referralNotesMessages(''))->validate();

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
}
