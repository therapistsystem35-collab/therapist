<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Analytics\Admin\Services\TherapistWhatsAppUsageService;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Filament\Admin\Concerns\ManagesAdminTherapistWhatsAppUsage;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AdminTherapistActivityTab extends Component
{
    use ManagesAdminTherapistWhatsAppUsage;
    use NotifiesWithFilament;

    public ?int $therapistId = null;

    public ?int $therapistUserId = null;

    public string $reminderMode = 'relative';

    public string $reminderModeLabel = '24 hours before';

    public string $reminderTimeLabel = '';

    protected TherapistWhatsAppUsageService $whatsappUsageService;

    public function boot(TherapistWhatsAppUsageService $whatsappUsageService): void
    {
        $this->whatsappUsageService = $whatsappUsageService;
    }

    public function mount(int $therapistId): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->therapistId = $therapistId;
        $this->loadTherapist($therapistId);
    }

    #[On('therapist-updated')]
    public function handleTherapistUpdated(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->loadTherapist($this->therapistId);
    }

    public function render(): View
    {
        return view('filament.admin.livewire.admin-therapist-activity-tab');
    }

    protected function loadTherapist(int $therapistId): void
    {
        $detail = app(TherapistAdminDetailService::class)->execute($therapistId);

        if ($detail === null) {
            abort(404);
        }

        $this->authorize('view', app(TherapistRepository::class)->findById($therapistId));

        $this->therapistUserId = $detail->therapistUserId;
        $this->reminderMode = $detail->reminderMode;
        $this->reminderModeLabel = $detail->reminderModeLabel;
        $this->reminderTimeLabel = $detail->reminderTimeLabel;

        $this->loadWhatsAppUsage();
    }
}
