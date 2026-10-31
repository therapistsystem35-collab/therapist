<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\AgenticAi\Services\AiUsageAdminService;
use App\Core\Audit\Actions\ClearSystemErrorsAction;
use App\Core\Audit\Models\SystemError;
use App\Core\Audit\Repositories\AuditLogRepository;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\Notifications\Actions\BroadcastNotificationAction;
use App\Domains\Notifications\DTO\BroadcastNotificationData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Models\Notification;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\Settings\DTO\UpdateActivationLimitSettingsDTO;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Users\Actions\CreateAdminUserAction;
use App\Domains\Users\DTO\CreateAdminUserData;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Wave 3 admin ops surfaces — thin list/read + a few writes for SPA parity.
 */
final class AdminOpsController extends Controller
{
    public function settings(AdminSettingService $settings): JsonResponse
    {
        Gate::authorize('viewAny', AdminSetting::class);
        $row = $settings->getOrCreate();

        return response()->json([
            'data' => [
                'maintenance_mode' => (bool) $row->maintenance_mode,
                'plans_purchase_enabled' => (bool) $row->plans_purchase_enabled,
                'waiting_list_enabled' => (bool) $row->waiting_list_enabled,
                'whatsapp_reminders_enabled' => (bool) $row->whatsapp_reminders_enabled,
                'payment_reminder' => (bool) $row->payment_reminder,
                'expiry_reminders' => (bool) $row->expiry_reminders,
                'activation_sends_per_therapist_per_hour' => (int) $row->activation_sends_per_therapist_per_hour,
                'activation_sends_per_patient_per_15min' => (int) $row->activation_sends_per_patient_per_15min,
            ],
        ]);
    }

    public function updateSettings(Request $request, AdminSettingService $settings): JsonResponse
    {
        $row = $settings->getOrCreate();
        Gate::authorize('update', $row);

        $validated = $request->validate([
            'group' => ['required', 'string', 'in:general,notifications,activation'],
            'payload' => ['required', 'array'],
        ]);

        match ($validated['group']) {
            'general' => $settings->updateGeneral(UpdateGeneralSettingsDTO::fromArray($validated['payload'])),
            'notifications' => $settings->updateNotifications(UpdateNotificationSettingsDTO::fromArray($validated['payload'])),
            'activation' => $settings->updateActivationLimits(UpdateActivationLimitSettingsDTO::fromArray($validated['payload'])),
        };

        return response()->json(['ok' => true]);
    }

    public function plans(SubscriptionPlanRepository $plans): JsonResponse
    {
        Gate::authorize('viewAny', SubscriptionPlan::class);

        return response()->json([
            'data' => $plans->listAll()->map(static fn (SubscriptionPlan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'price' => $plan->price,
                'is_active' => (bool) $plan->is_active,
            ])->values()->all(),
        ]);
    }

    public function expenses(): JsonResponse
    {
        Gate::authorize('viewAny', CompanyExpense::class);

        $rows = CompanyExpense::query()
            ->latest('id')
            ->limit(100)
            ->get(['id', 'payee', 'description', 'amount', 'currency', 'paid_at']);

        return response()->json(['data' => $rows]);
    }

    public function leads(): JsonResponse
    {
        Gate::authorize('viewAny', TherapistLead::class);

        $rows = TherapistLead::query()
            ->latest('id')
            ->limit(100)
            ->get(['id', 'name', 'phone', 'status', 'source']);

        return response()->json(['data' => $rows]);
    }

    public function contacts(): JsonResponse
    {
        Gate::authorize('viewAny', ContactSubmission::class);

        $rows = ContactSubmission::query()
            ->latest('id')
            ->limit(100)
            ->get(['id', 'name', 'email', 'subject', 'created_at']);

        return response()->json(['data' => $rows]);
    }

    public function errors(): JsonResponse
    {
        Gate::authorize('viewAny', SystemError::class);

        $rows = SystemError::query()
            ->latest('id')
            ->limit(100)
            ->get(['id', 'message_stack_trace', 'created_at'])
            ->map(static fn (SystemError $error): array => [
                'id' => $error->id,
                'message' => mb_substr((string) $error->message_stack_trace, 0, 200),
                'created_at' => $error->created_at?->toIso8601String(),
            ])
            ->all();

        return response()->json(['data' => $rows]);
    }

    public function clearErrors(ClearSystemErrorsAction $action): JsonResponse
    {
        Gate::authorize('deleteAny', SystemError::class);
        $deleted = $action->execute();

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }

    public function activity(AuditLogRepository $audit): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return response()->json([
            'data' => $audit->listRecent(50)->map(static fn ($log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public function storage(StorageService $storage): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return response()->json([
            'data' => $storage->listTherapistsWithUsage('')->take(100)->values()->all(),
        ]);
    }

    public function aiUsage(AiUsageAdminService $ai): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $filter = $ai->buildFilter('monthly', '', '');

        return response()->json(['data' => $ai->getSummary($filter)]);
    }

    public function blog(): JsonResponse
    {
        Gate::authorize('viewAny', BlogPost::class);

        $rows = BlogPost::query()
            ->latest('id')
            ->limit(50)
            ->get(['id', 'title', 'slug', 'locale', 'status', 'published_at']);

        return response()->json(['data' => $rows]);
    }

    public function admins(): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $rows = User::query()
            ->where('role', 'admin')
            ->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'email', 'is_active']);

        return response()->json(['data' => $rows]);
    }

    public function storeAdmin(Request $request, CreateAdminUserAction $action): JsonResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user = $action->execute(CreateAdminUserData::fromArray([
            ...$validated,
            'actor_id' => (int) $request->user()->getAuthIdentifier(),
        ]));

        return response()->json(['data' => ['id' => $user->id]], 201);
    }

    public function broadcast(Request $request, BroadcastNotificationAction $action): JsonResponse
    {
        Gate::authorize('broadcast', Notification::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', 'string', Rule::enum(BroadcastAudience::class)],
        ]);

        $result = $action->execute(new BroadcastNotificationData(
            audience: BroadcastAudience::from((string) $validated['audience']),
            title: (string) $validated['title'],
            message: (string) $validated['body'],
            actorUserId: (int) $request->user()->getAuthIdentifier(),
        ));

        return response()->json(['ok' => true, 'recipient_count' => $result['recipient_count']], 202);
    }
}
