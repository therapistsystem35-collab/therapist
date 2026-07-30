<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

final class NotificationBadge extends Component
{
    public int $count = 0;

    public string $variant = 'filament';

    public function mount(string $variant = 'filament', INotificationService $notificationService): void
    {
        $this->variant = in_array($variant, ['filament', 'laralcn'], true) ? $variant : 'filament';
        $this->refresh($notificationService);
    }

    #[On('refresh-sidebar')]
    public function refresh(INotificationService $notificationService): void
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
        if ($this->variant === 'laralcn') {
            return view('livewire.notification-badge-laralcn');
        }

        return view('livewire.notification-badge');
    }
}
