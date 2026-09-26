<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

final class NotificationBadge extends Component
{
    /**
     * Fallback poll when Echo is down. Kept long because healthy Reverb
     * updates the count via notification-inbox-unread.
     */
    public const POLL_INTERVAL_SECONDS = 120;

    public int $count = 0;

    public function mount(NotificationService $notificationService): void
    {
        $this->refresh($notificationService);
    }

    #[On('refresh-sidebar')]
    public function refresh(NotificationService $notificationService): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            $this->count = 0;

            return;
        }

        $this->count = $notificationService->unreadCount((int) $user->id);
    }

    /** Realtime path: apply unread_count from the WS payload without a global sidebar refresh. */
    #[On('notification-inbox-unread')]
    public function applyRealtimeUnreadCount(int $count): void
    {
        $this->count = max(0, $count);
    }

    public function render(): View
    {
        return view('livewire.notification-badge');
    }
}
