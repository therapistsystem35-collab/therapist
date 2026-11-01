<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Actions\BroadcastNotificationAction;
use App\Domains\Notifications\DTO\BroadcastNotificationData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Admin notification broadcast (Filament Admin\Pages\Notifications).
 *
 * GET  /api/admin/notifications/broadcast
 * GET  /api/admin/notifications/broadcast/users
 * POST /api/admin/notifications/broadcast/preview
 * POST /api/admin/notifications/broadcast
 */
final class AdminBroadcastController
{
    public function meta(Request $request, SubscriptionPlanRepository $plans): JsonResponse
    {
        $this->authorizeBroadcast($request);

        return response()->json([
            'data' => [
                'plans' => $plans->listAll(isActive: true)->map(static fn ($plan): array => [
                    'id' => EncryptedId::encode((int) $plan->id),
                    'name' => (string) $plan->name,
                ])->values()->all(),
            ],
        ]);
    }

    public function users(Request $request, NotificationService $notifications): JsonResponse
    {
        $this->authorizeBroadcast($request);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'exclude' => ['sometimes', 'array', 'max:50'],
            'exclude.*' => ['string'],
        ]);

        $rows = $notifications->searchBroadcastUsers(
            (string) ($validated['q'] ?? ''),
            8,
            $this->decodeIds($validated['exclude'] ?? []),
        );

        $phones = app(PhoneDisplayFormatter::class);

        return response()->json([
            'data' => array_map(static function (array $row) use ($phones): array {
                return [
                    'id' => EncryptedId::encode((int) $row['id']),
                    'name' => $row['name'],
                    'role' => $row['role'],
                    'phone' => $row['phone'],
                    'phone_display' => $phones->format($row['phone']),
                    'email' => $row['email'],
                ];
            }, $rows),
        ]);
    }

    public function preview(Request $request, NotificationService $notifications): JsonResponse
    {
        $this->authorizeBroadcast($request);

        $audience = $this->audience($request);
        $userIds = $audience === BroadcastAudience::SpecificUser ? $this->decodeIds($request->input('user_ids', [])) : [];
        $planId = $audience === BroadcastAudience::TherapistsByPlan ? $this->planId($request) : null;

        if ($audience === BroadcastAudience::SpecificUser && $userIds === []) {
            return response()->json(['data' => ['count' => 0]]);
        }

        if ($audience === BroadcastAudience::TherapistsByPlan && $planId === null) {
            return response()->json(['data' => ['count' => 0]]);
        }

        try {
            $count = count($notifications->resolveBroadcastRecipientIds($audience, $userIds, $planId));
        } catch (InvalidArgumentException) {
            $count = 0;
        }

        return response()->json(['data' => ['count' => $count]]);
    }

    public function store(Request $request, BroadcastNotificationAction $action): JsonResponse
    {
        $actor = $this->authorizeBroadcast($request);
        $audience = $this->audience($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:200'],
            'message' => ['required', 'string', 'min:1', 'max:5000'],
            'user_ids' => [
                Rule::requiredIf($audience === BroadcastAudience::SpecificUser),
                'array',
                Rule::when($audience === BroadcastAudience::SpecificUser, ['min:1']),
            ],
            'user_ids.*' => ['string'],
            'plan_id' => [
                Rule::requiredIf($audience === BroadcastAudience::TherapistsByPlan),
                'nullable',
                'string',
            ],
        ], [
            'audience.required' => 'Choose an audience.',
            'title.required' => 'Enter a title.',
            'message.required' => 'Enter a message.',
            'user_ids.required' => 'Select at least one user.',
            'user_ids.min' => 'Select at least one user.',
            'plan_id.required' => 'Select a subscription plan.',
        ]);

        $userIds = $audience === BroadcastAudience::SpecificUser ? $this->decodeIds($validated['user_ids'] ?? []) : [];
        $planId = $audience === BroadcastAudience::TherapistsByPlan ? $this->planId($request) : null;

        if ($audience === BroadcastAudience::TherapistsByPlan
            && ($planId === null || ! SubscriptionPlan::query()->whereKey($planId)->exists())) {
            throw ValidationException::withMessages(['plan_id' => 'Selected plan is invalid.']);
        }

        try {
            $result = $action->execute(new BroadcastNotificationData(
                audience: $audience,
                title: trim((string) $validated['title']),
                message: trim((string) $validated['message']),
                actorUserId: (int) $actor->id,
                specificUserIds: $userIds,
                subscriptionPlanId: $planId,
            ));
        } catch (AuthorizationException $exception) {
            throw ValidationException::withMessages(['audience' => $exception->getMessage()]);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['audience' => $exception->getMessage()]);
        }

        return response()->json([
            'data' => ['recipient_count' => $result['recipient_count']],
        ]);
    }

    private function authorizeBroadcast(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        Gate::authorize('broadcast', Notification::class);

        return $actor;
    }

    private function audience(Request $request): BroadcastAudience
    {
        $validated = $request->validate([
            'audience' => ['required', 'string', Rule::enum(BroadcastAudience::class)],
        ], [
            'audience.required' => 'Choose an audience.',
        ]);

        return BroadcastAudience::from((string) $validated['audience']);
    }

    /**
     * @param  list<mixed>  $encrypted
     * @return list<int>
     */
    private function decodeIds(array $encrypted): array
    {
        $ids = [];

        foreach ($encrypted as $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }
            $ids[] = EncryptedId::decode($value);
        }

        return array_values(array_unique($ids));
    }

    private function planId(Request $request): ?int
    {
        $raw = $request->input('plan_id');

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return EncryptedId::decode($raw);
    }
}
