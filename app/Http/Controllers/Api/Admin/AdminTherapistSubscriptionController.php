<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionWithOptionalExtraDaysAction;
use App\Domains\Subscriptions\Actions\GrantReferralGiftToTherapistAction;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionWithOptionalExtraDaysData;
use App\Domains\Subscriptions\DTO\GrantReferralGiftData;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\History\EndDateChange;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Repositories\AddValidityDayRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Requests\SubscriptionAssignmentRules;
use App\Domains\Subscriptions\Requests\TherapistSubscriptionHistoryRules;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Http\Controllers\Api\Admin\Support\AdminTherapistLocator;
use App\Http\Data\Admin\Therapists\TherapistSubscriptionsData;
use App\Http\Resources\MutationResultResource;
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

        $validated = $request->validate(TherapistSubscriptionHistoryRules::rules());

        $history = $subscriptions->paginateForTherapist((int) $profile->user_id, [
            'search' => (string) ($validated['search'] ?? ''),
            'status' => (string) ($validated['status'] ?? 'all'),
        ], 10, (int) ($validated['page'] ?? 1));

        $days = $validityDays->paginateForTherapist((int) $profile->user_id, 10, (int) ($validated['validity_page'] ?? 1));

        return new JsonResponse(['data' => TherapistSubscriptionsData::forDetail($detail, $history, $days, EndDateChange::recentFor((int) $profile->user_id))]);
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

        return MutationResultResource::of(['assigned' => true, 'extra_days_failed' => $result->extraDaysFailed]);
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

        return MutationResultResource::of(['added' => true]);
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

        return MutationResultResource::of(['sent' => true]);
    }
}
