<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Actions\BroadcastNotificationAction;
use App\Domains\Notifications\DTO\BroadcastNotificationData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Requests\BroadcastNotificationRules;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Users\Models\User;
use App\Http\Data\Admin\Broadcast\BroadcastOptionsData;
use App\Http\Data\Admin\Broadcast\BroadcastPreviewData;
use App\Http\Data\Admin\Broadcast\BroadcastUserData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Admin notification broadcast.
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

        return new JsonResponse(['data' => BroadcastOptionsData::forPlans($plans->listAll(isActive: true))]);
    }

    public function users(Request $request, NotificationService $notifications): JsonResponse
    {
        $this->authorizeBroadcast($request);

        $validated = $request->validate(BroadcastNotificationRules::users());

        $rows = $notifications->searchBroadcastUsers(
            (string) ($validated['q'] ?? ''),
            8,
            $this->decodeIds($validated['exclude'] ?? []),
        );

        return new JsonResponse(['data' => array_map(BroadcastUserData::forRow(...), array_values($rows))]);
    }

    public function preview(Request $request, NotificationService $notifications): JsonResponse
    {
        $this->authorizeBroadcast($request);

        $audience = $this->audience($request);
        $userIds = $audience === BroadcastAudience::SpecificUser ? $this->decodeIds($request->input('user_ids', [])) : [];
        $planId = $audience === BroadcastAudience::TherapistsByPlan ? $this->planId($request) : null;
        $count = 0;

        $ready = ! ($audience === BroadcastAudience::SpecificUser && $userIds === [])
            && ! ($audience === BroadcastAudience::TherapistsByPlan && $planId === null);

        if ($ready) {
            try {
                $count = count($notifications->resolveBroadcastRecipientIds($audience, $userIds, $planId));
            } catch (InvalidArgumentException) {
                $count = 0;
            }
        }

        return new JsonResponse(['data' => new BroadcastPreviewData((int) $count)]);
    }

    public function store(Request $request, BroadcastNotificationAction $action, SubscriptionPlanRepository $plans): JsonResponse
    {
        $actor = $this->authorizeBroadcast($request);
        $audience = $this->audience($request);

        $validated = $request->validate(BroadcastNotificationRules::api($audience), BroadcastNotificationRules::apiMessages());

        $userIds = $audience === BroadcastAudience::SpecificUser ? $this->decodeIds($validated['user_ids'] ?? []) : [];
        $planId = $audience === BroadcastAudience::TherapistsByPlan ? $this->planId($request) : null;

        if ($audience === BroadcastAudience::TherapistsByPlan
            && ($planId === null || $plans->find($planId) === null)) {
            throw ValidationException::withMessages(['plan_id' => BroadcastNotificationRules::PLAN_INVALID]);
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
        } catch (AuthorizationException|InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['audience' => $exception->getMessage()]);
        }

        return MutationResultResource::of(['recipient_count' => (int) $result['recipient_count']]);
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
        $validated = $request->validate(BroadcastNotificationRules::audienceField(), BroadcastNotificationRules::audienceMessages());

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
