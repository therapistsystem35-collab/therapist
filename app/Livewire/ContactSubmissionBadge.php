<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class ContactSubmissionBadge extends Component
{
    /** Visible-sidebar poll interval (seconds). Kept with short unviewed COUNT cache. */
    public const POLL_INTERVAL_SECONDS = 45;

    public int $count = 0;

    public function mount(ContactSubmissionAdminService $adminService): void
    {
        $this->refresh($adminService);
    }

    #[On('refresh-sidebar')]
    public function refresh(ContactSubmissionAdminService $adminService): void
    {
        $this->count = $adminService->getUnviewedCount();
    }

    public function render(): View
    {
        return view('livewire.contact-submission-badge');
    }
}
