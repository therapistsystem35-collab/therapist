<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

final class CaseAgentBriefUsageMeter extends Component
{
    public int $used = 0;

    public int $limit = 40;

    public int $percent = 0;

    public bool $enabled = false;

    public function mount(CaseAgentBriefUsageRepository $usageRepository): void
    {
        $this->loadSnapshot($usageRepository);
    }

    #[On('case-agent-brief-usage-changed')]
    public function refresh(CaseAgentBriefUsageRepository $usageRepository): void
    {
        $this->loadSnapshot($usageRepository);
    }

    public function render(): View
    {
        return view('filament.physio.livewire.case-agent-brief-usage-meter');
    }

    private function loadSnapshot(CaseAgentBriefUsageRepository $usageRepository): void
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->isPhysioTherapist()) {
            $this->used = 0;
            $this->limit = $usageRepository->defaultLimit();
            $this->percent = 0;
            $this->enabled = false;

            return;
        }

        $snapshot = $usageRepository->snapshot((int) $user->id);
        $this->used = $snapshot->used;
        $this->limit = $snapshot->limit;
        $this->percent = $snapshot->percent;
        $this->enabled = $snapshot->enabled;
    }
}
