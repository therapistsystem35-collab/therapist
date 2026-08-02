<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\AiAssistant\Actions\RouteCopilotMessageAction;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\Subscriptions\Addons\Interface\Services\IAddonAccessService;
use App\Domains\Subscriptions\Services\ExpiryNoticeService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Pages\PatientCaseDetail;
use App\Filament\Physio\Patients\Pages\PatientCases;
use App\Filament\Physio\Patients\Pages\PatientFolder;
use App\Filament\Physio\Patients\Pages\PatientMedicalHistory;
use App\Filament\Physio\Patients\Pages\PatientProfile;
use App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/**
 * Physio-panel Therapist Copilot shell: floating avatar, chat panel, and
 * message routing via RouteCopilotMessageAction (Phase 1 orchestrator).
 */
class AiAssistantWidget extends Component
{
    private const PATIENT_SCOPED_PAGES = [
        PatientProfile::class,
        PatientCases::class,
        PatientCaseDetail::class,
        PatientFolder::class,
        PatientMedicalHistory::class,
        PatientSubjectiveInfo::class,
    ];

    private const UNAVAILABLE_REPLY = 'Copilot is temporarily unavailable. Please try again in a moment.';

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

        if (! config('ai-assistant.require_addon')) {
            $this->visible = true;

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

    /**
     * Route a therapist message and return the assistant reply text.
     *
     * The Blade shell shows the user bubble + typing indicator immediately
     * (Alpine), then typewriter-streams this return value into the panel.
     *
     * @param  string|null  $message  Explicit body from Alpine; falls back to $draft (tests).
     */
    public function send(RouteCopilotMessageAction $action, ?string $message = null): string
    {
        $text = trim($message ?? $this->draft);

        if ($text === '') {
            return '';
        }

        $user = auth()->user();

        if (! $user instanceof User) {
            return '';
        }

        $this->messages[] = [
            'role' => 'user',
            'text' => $text,
        ];

        $this->draft = '';

        try {
            $reply = $action->execute(new CopilotMessageData(
                therapistId: (int) $user->id,
                message: $text,
                pageClass: $this->currentPage,
                patientMode: $this->isPatientMode,
            ));

            $replyText = $reply->text;
        } catch (GeminiInteractionException $e) {
            $replyText = self::UNAVAILABLE_REPLY;

            report($e);
        } catch (Throwable $e) {
            $replyText = self::UNAVAILABLE_REPLY;

            report($e);
        }

        $this->messages[] = [
            'role' => 'assistant',
            'text' => $replyText,
        ];

        return $replyText;
    }

    public function render(): View
    {
        return view('livewire.ai-assistant-widget');
    }
}
