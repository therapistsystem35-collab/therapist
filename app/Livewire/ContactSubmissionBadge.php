<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Contact\Services\Contracts\IContactSubmissionAdminService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class ContactSubmissionBadge extends Component
{
    public int $count = 0;

    public string $variant = 'filament';

    public function mount(IContactSubmissionAdminService $adminService, string $variant = 'filament'): void
    {
        $this->variant = in_array($variant, ['filament', 'laralcn'], true) ? $variant : 'filament';
        $this->refresh($adminService);
    }

    #[On('refresh-sidebar')]
    public function refresh(IContactSubmissionAdminService $adminService): void
    {
        $this->count = $adminService->getUnviewedCount();
    }

    public function render(): View
    {
        if ($this->variant === 'laralcn') {
            return view('livewire.contact-submission-badge-laralcn');
        }

        return view('livewire.contact-submission-badge');
    }
}
