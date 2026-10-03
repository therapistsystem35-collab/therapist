<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Notifications\Support\ExportReadyDownloadGate;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Panel-wide listener: Echo export_ready → authorize → browser download.
 * Mounted once via filament-realtime-echo (not NotificationBadge — that can mount twice).
 */
final class ExportAutoDownload extends Component
{
    #[On('export-ready-auto-download')]
    public function downloadReadyExport(int $id): void
    {
        if ($id <= 0) {
            return;
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $notification = app(NotificationService::class)->findForUser($id, (int) $user->id);

        if ($notification === null) {
            return;
        }

        $downloadUrl = ExportReadyDownloadGate::actionUrl($notification);

        if ($downloadUrl === null) {
            return;
        }

        $this->dispatch('download-notification-export', url: $downloadUrl);
    }

    public function render(): View
    {
        return view('livewire.export-auto-download');
    }
}
