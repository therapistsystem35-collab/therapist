<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\Subscriptions\Addons\Interface\Services\IAddonAccessService;
use App\Domains\Subscriptions\Services\ExpiryNoticeService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientAssessments;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientCases;
use App\Filament\Physio\Patients\Pages\PatientFiles;
use App\Filament\Physio\Patients\Pages\PatientFolder;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientRehabilitation;
use App\Filament\Physio\Patients\Pages\PatientSessionDetail;
use App\Filament\Physio\Patients\Pages\PatientSurgicalHistory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * UI shell only: mock chat widget used to test floating-button placement,
 * wire:navigate persistence, and patient/general mode detection. No AI
 * backend, no persistence beyond component state.
 */
class AiAssistantWidget extends Component
{
    private const PATIENT_SCOPED_PAGES = [
        PatientProfile::class,
        PatientCases::class,
        PatientCaseDetail::class,
        PatientSessionDetail::class,
        PatientAssessments::class,
        PatientFiles::class,
        PatientFolder::class,
        PatientMedicalHistory::class,
        PatientRehabilitation::class,
        PatientSurgicalHistory::class,
    ];

    public bool $open = false;

    public bool $visible = false;

    public string $draft = '';

    public string $currentPage = '';

    /** @var array<int, array{role: string, text: string}> */
    public array $messages = [];

    public function mount(): void
    {
        $this->refreshAccess();
    }

    #[On('ai-assistant-access-changed')]
    public function refreshAccess(): void
    {
        $user = auth()->user();

        if (! $user instanceof User || ! config('ai-assistant.enabled')) {
            $this->visible = false;

            return;
        }

        $this->visible = app(IAddonAccessService::class)
            ->hasActiveAddon((int) $user->id, ExpiryNoticeService::AI_ADDON_KEY);
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function setCurrentPage(string $pageClass): void
    {
        $this->currentPage = $pageClass;
    }

    public function getIsPatientModeProperty(): bool
    {
        return in_array($this->currentPage, self::PATIENT_SCOPED_PAGES, true);
    }

    public function send(): void
    {
        $text = trim($this->draft);

        if ($text === '') {
            return;
        }

        $this->messages[] = [
            'role' => 'user',
            'text' => $text,
        ];

        $mode = $this->isPatientMode ? 'Patient mode' : 'General mode';

        $this->messages[] = [
            'role' => 'assistant',
            'text' => "This is a mock reply from {$mode}.",
        ];

        $this->draft = '';
    }

    public function render(): View
    {
        return view('livewire.ai-assistant-widget');
    }
}
