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
    /** Visible-sidebar poll interval (seconds). Kept with short unread COUNT cache. */
    public const POLL_INTERVAL_SECONDS = 45;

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

    public function render(): View
    {
        return view('livewire.notification-badge');
    }
}
