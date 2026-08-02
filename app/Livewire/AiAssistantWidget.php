<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domains\AiAssistant\Actions\RecordCopilotTurnLogAction;
use App\Domains\AiAssistant\Actions\RouteCopilotMessageAction;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotPageContextData;
use App\Domains\AiAssistant\DTO\RecordCopilotTurnLogData;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Support\AiAssistantDebug;
use App\Domains\AiAssistant\Support\AiAssistantRateLimiter;
use App\Domains\AiAssistant\Support\AiAssistantToolProgress;
use App\Domains\AiAssistant\Support\CapCopilotHistory;
use App\Domains\AiAssistant\Support\LlmUsageAccumulator;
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
use Illuminate\Support\Str;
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

    private const RATE_LIMIT_REPLY = 'You’re sending messages too quickly. Please wait a moment and try again.';

    public bool $open = false;

    public bool $visible = false;

    public string $draft = '';

    public string $currentPage = '';

    /**
     * Hint-only page ids from the Filament marker (patient / case / session).
     *
     * @var array{patient_id?: int|null, case_id?: int|null, session_id?: int|null}
     */
    public array $pageContext = [];

    /** @var array<int, array{role: string, text: string}> */
    public array $messages = [];

    /** Random id for this chat-box lifetime (not a therapy session FK). */
    public string $chatSessionId = '';

    public function mount(): void
    {
        if ($this->chatSessionId === '') {
            $this->chatSessionId = (string) Str::uuid();
        }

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

    /**
     * @param  array{patient_id?: mixed, case_id?: mixed, session_id?: mixed}  $context
     */
    public function setPageContext(array $context = []): void
    {
        $parsed = CopilotPageContextData::fromArray($context);

        $this->pageContext = array_filter([
            'patient_id' => $parsed->patientId,
            'case_id' => $parsed->caseId,
            'session_id' => $parsed->sessionId,
        ], static fn (mixed $value): bool => $value !== null);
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

        if (! AiAssistantRateLimiter::attempt((int) $user->id)) {
            $this->messages[] = [
                'role' => 'user',
                'text' => $text,
            ];
            $this->draft = '';

            $this->messages[] = [
                'role' => 'assistant',
                'text' => self::RATE_LIMIT_REPLY,
            ];

            AiAssistantDebug::beginTurn();
            AiAssistantDebug::step('widget.send.rate_limited', [
                'therapist_id' => (int) $user->id,
            ]);
            AiAssistantDebug::endTurn();

            app(LlmUsageAccumulator::class)->reset();
            $this->recordTurnLog(
                therapistId: (int) $user->id,
                prompt: $text,
                response: self::RATE_LIMIT_REPLY,
                durationMs: 0,
            );

            return self::RATE_LIMIT_REPLY;
        }

        $history = CapCopilotHistory::cap(array_values(array_filter(
            $this->messages,
            static fn (array $message): bool => isset($message['role'], $message['text'])
                && is_string($message['role'])
                && is_string($message['text'])
                && $message['text'] !== '',
        )));

        $this->messages[] = [
            'role' => 'user',
            'text' => $text,
        ];

        $this->draft = '';

        if ($this->chatSessionId === '') {
            $this->chatSessionId = (string) Str::uuid();
        }

        $progress = app(AiAssistantToolProgress::class);
        $progress->clear();
        $progress->listen(function (string $html): void {
            $this->stream('copilotToolStatus', $html, true);
        });
        $progress->checkpoint('Understanding your question…');

        $usage = app(LlmUsageAccumulator::class);
        $usage->reset();
        $started = hrtime(true);

        $trace = AiAssistantDebug::beginTurn();
        AiAssistantDebug::step('widget.send.start', [
            'prompt' => $text,
            'therapist_id' => (int) $user->id,
            'chat_session_id' => $this->chatSessionId,
            'page' => $this->currentPage,
            'patient_mode' => $this->isPatientMode,
            'page_context' => $this->pageContext,
            'history_count' => count($history),
            'history' => $history,
            'trace' => $trace,
        ]);

        $replyText = self::UNAVAILABLE_REPLY;

        try {
            $reply = $action->execute(new CopilotMessageData(
                therapistId: (int) $user->id,
                message: $text,
                pageClass: $this->currentPage,
                patientMode: $this->isPatientMode,
                pageContext: CopilotPageContextData::fromArray($this->pageContext),
                history: $history,
                chatSessionId: $this->chatSessionId,
            ));

            $replyText = $reply->text;

            AiAssistantDebug::step('widget.send.reply', [
                'capability' => $reply->capability->value,
                'confidence' => $reply->confidence,
                'reply' => $replyText,
            ]);
        } catch (GeminiInteractionException $e) {
            $replyText = self::UNAVAILABLE_REPLY;

            AiAssistantDebug::step('widget.send.gemini_exception', [
                'message' => $e->getMessage(),
            ]);

            report($e);
        } catch (Throwable $e) {
            $replyText = self::UNAVAILABLE_REPLY;

            AiAssistantDebug::step('widget.send.exception', [
                'class' => $e::class,
                'message' => $e->getMessage(),
            ]);

            report($e);
        } finally {
            $progress->clear();
            AiAssistantDebug::step('widget.send.done', [
                'reply' => $replyText,
            ]);
            AiAssistantDebug::endTurn();

            $this->recordTurnLog(
                therapistId: (int) $user->id,
                prompt: $text,
                response: $replyText,
                durationMs: (int) ((hrtime(true) - $started) / 1_000_000),
            );
        }

        $this->messages[] = [
            'role' => 'assistant',
            'text' => $replyText,
        ];

        return $replyText;
    }

    private function recordTurnLog(
        int $therapistId,
        string $prompt,
        ?string $response,
        int $durationMs,
    ): void {
        $totals = app(LlmUsageAccumulator::class)->totals();
        $acc = app(LlmUsageAccumulator::class);

        app(RecordCopilotTurnLogAction::class)->execute(new RecordCopilotTurnLogData(
            chatSessionId: $this->chatSessionId !== '' ? $this->chatSessionId : (string) Str::uuid(),
            therapistId: $therapistId,
            prompt: $prompt,
            response: $response,
            promptTokens: $totals->promptTokens,
            responseTokens: $totals->completionTokens,
            totalTokens: $totals->totalTokens,
            durationMs: max(0, $durationMs),
            toolDomain: $acc->toolDomain(),
            toolsLoaded: $acc->toolsLoaded(),
            llmCalls: $acc->llmCalls(),
            toolProfile: $acc->toolProfile(),
            toolSchemaTokens: $acc->toolSchemaTokens(),
            toolResultTokens: $acc->toolResultTokens(),
            responseStrategy: $acc->responseStrategy()->value,
        ));
    }

    public function render(): View
    {
        return view('livewire.ai-assistant-widget');
    }
}
