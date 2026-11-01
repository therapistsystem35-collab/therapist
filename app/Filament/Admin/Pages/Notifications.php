<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Notifications\Actions\BroadcastNotificationAction;
use App\Domains\Notifications\DTO\BroadcastNotificationData;
use App\Domains\Notifications\Enums\BroadcastAudience;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Filament\Shared\Pages\BaseNotificationsPage;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use UnitEnum;

class Notifications extends BaseNotificationsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?int $navigationSort = 34;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    /**
     * @var array{
     *     audience: string,
     *     title: string,
     *     message: string,
     *     user_search: string,
     *     plan_id: string
     * }
     */
    public array $broadcastData = [
        'audience' => 'all_users',
        'title' => '',
        'message' => '',
        'user_search' => '',
        'plan_id' => '',
    ];

    /** @var list<array{id: int, name: string, role: string, phone: ?string, email: ?string, label: string}> */
    public array $broadcastUserSuggestions = [];

    /**
     * Compact selected targets for chips (name + role only).
     *
     * @var list<array{id: int, name: string, role: string}>
     */
    public array $broadcastSelectedUsers = [];

    public int $broadcastRecipientPreviewCount = 0;

    public static function getSlug(?\Filament\Panel $panel = null): string
    {
        return 'notifications';
    }

    public function mount(): void
    {
        parent::mount();

        if (config('theralink.react_preview') && SpaController::previewAllowsUser(request())) {
            $this->redirect('/next/admin-dashboard/notifications', navigate: false);

            return;
        }

        $this->refreshBroadcastRecipientPreview();
    }

    public function resetBroadcastForm(): void
    {
        $this->resetValidation();
        $this->broadcastData = [
            'audience' => 'all_users',
            'title' => '',
            'message' => '',
            'user_search' => '',
            'plan_id' => '',
        ];
        $this->broadcastUserSuggestions = [];
        $this->broadcastSelectedUsers = [];
        $this->refreshBroadcastRecipientPreview();
    }

    public function updatedBroadcastDataAudience(): void
    {
        if ($this->broadcastData['audience'] !== BroadcastAudience::SpecificUser->value) {
            $this->broadcastData['user_search'] = '';
            $this->broadcastUserSuggestions = [];
            $this->broadcastSelectedUsers = [];
        }

        if ($this->broadcastData['audience'] !== BroadcastAudience::TherapistsByPlan->value) {
            $this->broadcastData['plan_id'] = '';
        }

        $this->refreshBroadcastRecipientPreview();
    }

    public function updatedBroadcastDataPlanId(): void
    {
        $this->refreshBroadcastRecipientPreview();
    }

    public function updatedBroadcastDataUserSearch(): void
    {
        $term = trim((string) ($this->broadcastData['user_search'] ?? ''));

        if ($term === '') {
            $this->broadcastUserSuggestions = [];

            return;
        }

        $this->broadcastUserSuggestions = app(NotificationService::class)
            ->searchBroadcastUsers($term, 8, $this->selectedBroadcastUserIds());
    }

    public function selectBroadcastUser(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        if (in_array($userId, $this->selectedBroadcastUserIds(), true)) {
            return;
        }

        $match = collect($this->broadcastUserSuggestions)
            ->first(static fn (array $row): bool => (int) $row['id'] === $userId);

        if ($match === null) {
            $term = trim((string) ($this->broadcastData['user_search'] ?? ''));
            if ($term !== '') {
                $results = app(NotificationService::class)->searchBroadcastUsers(
                    $term,
                    8,
                    $this->selectedBroadcastUserIds(),
                );
                $match = collect($results)
                    ->first(static fn (array $row): bool => (int) $row['id'] === $userId);
            }
        }

        if ($match === null) {
            $match = app(NotificationService::class)->findBroadcastSelectableUser($userId);
        }

        if ($match === null) {
            return;
        }

        $this->broadcastSelectedUsers[] = [
            'id' => (int) $match['id'],
            'name' => (string) $match['name'],
            'role' => (string) $match['role'],
        ];

        $this->broadcastData['user_search'] = '';
        $this->broadcastUserSuggestions = [];
        $this->refreshBroadcastRecipientPreview();
    }

    public function removeBroadcastUser(int $userId): void
    {
        $this->broadcastSelectedUsers = collect($this->broadcastSelectedUsers)
            ->reject(static fn (array $row): bool => (int) $row['id'] === $userId)
            ->values()
            ->all();

        $term = trim((string) ($this->broadcastData['user_search'] ?? ''));
        if ($term !== '') {
            $this->broadcastUserSuggestions = app(NotificationService::class)
                ->searchBroadcastUsers($term, 8, $this->selectedBroadcastUserIds());
        }

        $this->refreshBroadcastRecipientPreview();
    }

    public function refreshBroadcastRecipientPreview(): void
    {
        $audience = BroadcastAudience::tryFrom((string) ($this->broadcastData['audience'] ?? ''));

        if ($audience === null) {
            $this->broadcastRecipientPreviewCount = 0;

            return;
        }

        $specificIds = $this->selectedBroadcastUserIds();
        $planId = $this->selectedBroadcastPlanId();

        if ($audience === BroadcastAudience::SpecificUser && $specificIds === []) {
            $this->broadcastRecipientPreviewCount = 0;

            return;
        }

        if ($audience === BroadcastAudience::TherapistsByPlan && $planId === null) {
            $this->broadcastRecipientPreviewCount = 0;

            return;
        }

        try {
            $ids = app(NotificationService::class)->resolveBroadcastRecipientIds(
                $audience,
                $specificIds,
                $planId,
            );
            $this->broadcastRecipientPreviewCount = count($ids);
        } catch (InvalidArgumentException) {
            $this->broadcastRecipientPreviewCount = 0;
        }
    }

    public function prepareBroadcast(): void
    {
        $this->validate($this->broadcastRules(), $this->broadcastMessages());
        $this->refreshBroadcastRecipientPreview();

        $audience = BroadcastAudience::from((string) $this->broadcastData['audience']);

        if ($audience->isBulk()) {
            $this->dispatch('open-broadcast-confirm');

            return;
        }

        $this->confirmBroadcastSend();
    }

    public function confirmBroadcastSend(): void
    {
        $this->authorize('broadcast', Notification::class);

        $this->validate($this->broadcastRules(), $this->broadcastMessages());
        $this->refreshBroadcastRecipientPreview();

        $audience = BroadcastAudience::from((string) $this->broadcastData['audience']);
        $specificIds = $audience === BroadcastAudience::SpecificUser
            ? $this->selectedBroadcastUserIds()
            : [];
        $planId = $audience === BroadcastAudience::TherapistsByPlan
            ? $this->selectedBroadcastPlanId()
            : null;

        try {
            $result = app(BroadcastNotificationAction::class)->execute(new BroadcastNotificationData(
                audience: $audience,
                title: trim((string) $this->broadcastData['title']),
                message: trim((string) $this->broadcastData['message']),
                actorUserId: (int) auth()->id(),
                specificUserIds: $specificIds,
                subscriptionPlanId: $planId,
            ));
        } catch (AuthorizationException $exception) {
            FilamentNotification::make()
                ->title('Broadcast not allowed')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        } catch (InvalidArgumentException $exception) {
            FilamentNotification::make()
                ->title('Broadcast failed')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $count = $result['recipient_count'];

        FilamentNotification::make()
            ->title('Broadcast queued')
            ->body($count === 1
                ? 'Sending to 1 recipient.'
                : "Sending to {$count} recipients.")
            ->success()
            ->send();

        $this->resetBroadcastForm();
        $this->dispatch('close-broadcast-modal');
    }

    /**
     * Active subscription plans for the broadcast plan picker.
     *
     * @return Collection<int, SubscriptionPlan>
     */
    public function getBroadcastSubscriptionPlansProperty(): Collection
    {
        return app(SubscriptionPlanRepository::class)->listAll(isActive: true);
    }

    /**
     * @return list<int>
     */
    private function selectedBroadcastUserIds(): array
    {
        return collect($this->broadcastSelectedUsers)
            ->map(static fn (array $row): int => (int) ($row['id'] ?? 0))
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    private function selectedBroadcastPlanId(): ?int
    {
        $raw = trim((string) ($this->broadcastData['plan_id'] ?? ''));

        if ($raw === '') {
            return null;
        }

        $planId = (int) $raw;

        return $planId > 0 ? $planId : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function broadcastRules(): array
    {
        $audience = (string) ($this->broadcastData['audience'] ?? '');

        return [
            'broadcastData.audience' => [
                'required',
                'string',
                Rule::enum(BroadcastAudience::class),
            ],
            'broadcastData.title' => ['required', 'string', 'min:1', 'max:200'],
            'broadcastData.message' => ['required', 'string', 'min:1', 'max:5000'],
            'broadcastSelectedUsers' => [
                Rule::requiredIf($audience === BroadcastAudience::SpecificUser->value),
                'array',
                Rule::when(
                    $audience === BroadcastAudience::SpecificUser->value,
                    ['min:1'],
                ),
            ],
            'broadcastSelectedUsers.*.id' => ['integer', 'min:1'],
            'broadcastData.plan_id' => [
                Rule::requiredIf($audience === BroadcastAudience::TherapistsByPlan->value),
                'nullable',
                'integer',
                'exists:subscription_plans,id',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function broadcastMessages(): array
    {
        return [
            'broadcastData.audience.required' => 'Choose an audience.',
            'broadcastData.title.required' => 'Enter a title.',
            'broadcastData.message.required' => 'Enter a message.',
            'broadcastSelectedUsers.required' => 'Select at least one user.',
            'broadcastSelectedUsers.min' => 'Select at least one user.',
            'broadcastData.plan_id.required' => 'Select a subscription plan.',
            'broadcastData.plan_id.exists' => 'Selected plan is invalid.',
        ];
    }
}
