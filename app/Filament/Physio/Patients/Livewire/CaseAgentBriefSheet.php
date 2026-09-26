<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\AgenticAi\Actions\CompareCaseAgentBriefAction;
use App\Core\AgenticAi\Actions\QueueCaseAgentBriefAction;
use App\Core\AgenticAi\DTO\CaseAgentBriefSheetView;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitReachedException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefNotEnabledException;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Services\CaseAgentBriefSheetQuery;
use App\Core\AgenticAi\Services\CaseAgentCaseAccess;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class CaseAgentBriefSheet extends Component
{
    use AuthorizesPhysioPatientAccess;
    use NotifiesWithFilament;

    #[Locked]
    public int $patientId = 0;

    #[Locked]
    public int $caseId = 0;

    public bool $open = false;

    public bool $caseClosed = false;

    public bool $canGenerate = false;

    public bool $atLimit = false;

    public string $status = 'idle';

    public string $failedMessage = '';

    public string $generateIdleLabel = 'Start';

    public string $generateBusyLabel = 'Starting…';

    public int $stepIndex = 0;

    /** @var list<string> */
    public array $pendingSteps = [
        'Reading the case',
        'Selecting clinical references',
        'Attaching knowledge',
        'Drafting the brief',
        'Preparing the Arabic version',
        'Saving',
    ];

    public string $briefLocale = 'en';

    public string $sheetTab = 'brief';

    public bool $hasEnglish = false;

    public bool $hasArabic = false;

    public bool $hasSnapshot = false;

    public bool $historyViewOpen = false;

    public bool $historyDeleteOpen = false;

    /** @var array<string, list<array{path: string, kind: string, before: ?string, after: ?string}>> */
    public array $diffGroups = [];

    /** @var list<array{heading: string, body: string, lines: list<string>}> */
    public array $sections = [];

    /** @var list<array{heading: string, body: string, lines: list<string>}> */
    public array $sectionsEn = [];

    /** @var list<array{heading: string, body: string, lines: list<string>}> */
    public array $sectionsAr = [];

    /** @var list<array{id: string, when: string, preview: string, canDelete: bool}> */
    public array $historyItems = [];

    #[Locked]
    public int $historyBriefId = 0;

    public string $historyWhen = '';

    public bool $historyCanDelete = false;

    /** @var list<array{heading: string, body: string, lines: list<string>}> */
    public array $historySections = [];

    public function mount(int $patientId, int $caseId): void
    {
        $this->assertOwnedCase($patientId, $caseId);
        $this->patientId = $patientId;
        $this->caseId = $caseId;
        $this->hydrateBrief();
    }

    #[On('open-case-agent-brief')]
    public function openSheet(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);
        $this->hydrateBrief();
        $this->open = true;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function start(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);

        if ($this->caseClosed) {
            $this->notifyError('This case is closed.');

            return;
        }

        $brief = app(CaseAgentBriefRepository::class)->findOwnedForTherapist(
            $this->caseId,
            $this->therapistUserId(),
        );

        if ($brief instanceof CaseAgentBrief) {
            $this->authorize('update', $brief);
        } else {
            $this->authorize('create', CaseAgentBrief::class);
        }

        try {
            app(QueueCaseAgentBriefAction::class)->execute(new LoadCaseAgentContextData(
                patientId: $this->patientId,
                caseId: $this->caseId,
                actingTherapistId: $this->therapistUserId(),
            ));
        } catch (CaseAgentBriefLimitReachedException|CaseAgentBriefCannotGenerateException|CaseAgentBriefNotEnabledException $exception) {
            $this->failedMessage = $exception->getMessage();
            $this->hydrateBrief();
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->briefLocale = 'en';
        $this->hydrateBrief();
        $this->dispatch('case-agent-brief-usage-changed');
    }

    public function showEnglish(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);
        $this->sheetTab = 'brief';
        $this->briefLocale = 'en';
        $this->sections = $this->sectionsEn !== [] ? $this->sectionsEn : $this->sectionsAr;
    }

    public function showArabic(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);
        $this->sheetTab = 'brief';
        $this->briefLocale = 'ar';
        $this->sections = $this->sectionsAr !== [] ? $this->sectionsAr : $this->sectionsEn;
    }

    public function showDiff(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);
        $this->sheetTab = 'diff';

        $brief = app(CaseAgentBriefRepository::class)->findOwnedForTherapist(
            $this->caseId,
            $this->therapistUserId(),
        );

        if (! $brief instanceof CaseAgentBrief) {
            $this->resetDiffState();

            return;
        }

        $this->authorize('view', $brief);

        $snapshot = is_array($brief->request_context) ? $brief->request_context : [];
        $this->hasSnapshot = $snapshot !== [];

        if ($snapshot === []) {
            $this->diffGroups = [];

            return;
        }

        try {
            $result = app(CompareCaseAgentBriefAction::class)->execute(
                new LoadCaseAgentContextData(
                    patientId: $this->patientId,
                    caseId: $this->caseId,
                    actingTherapistId: $this->therapistUserId(),
                ),
                $snapshot,
            );
        } catch (CaseAgentBriefCannotGenerateException) {
            $this->diffGroups = [];
            $this->notifyError('The case could not be loaded for comparison.');

            return;
        }

        $this->hasSnapshot = $result->hasSnapshot;
        $this->diffGroups = $result->groups;
    }

    public function showHistory(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);
        $this->sheetTab = 'history';
        $this->loadHistoryItems();
    }

    public function openHistoryAt(int $index): void
    {
        $this->openHistoryBrief($this->historyItemIdAt($index));
    }

    public function askDiscardHistoryAt(int $index): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);

        $brief = $this->ownedHistoryBrief($this->historyItemIdAt($index));

        if ($brief->status !== CaseAgentBriefStatus::Archived) {
            abort(403);
        }

        $this->authorize('delete', $brief);

        $this->historyBriefId = (int) $brief->id;
        $this->historyWhen = $brief->created_at?->timezone((string) config('app.timezone'))->format('j M Y H:i') ?? '';
        $this->historyCanDelete = true;
        $this->historyViewOpen = false;
        $this->historyDeleteOpen = true;
    }

    public function openHistoryBrief(string $encryptedId): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);

        $brief = $this->ownedHistoryBrief($encryptedId);
        $this->authorize('view', $brief);

        $this->historyBriefId = (int) $brief->id;
        $this->historyWhen = $brief->created_at?->timezone((string) config('app.timezone'))->format('j M Y H:i') ?? '';
        $this->historyCanDelete = $brief->status === CaseAgentBriefStatus::Archived;
        $this->historySections = $this->sheetQuery()->historyCards($brief);
        $this->historyDeleteOpen = false;
        $this->historyViewOpen = true;
    }

    public function resetHistoryView(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);
        $this->historyBriefId = 0;
        $this->historyWhen = '';
        $this->historyCanDelete = false;
        $this->historySections = [];
        $this->historyViewOpen = false;
    }

    public function closeHistoryDelete(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);
        $this->historyDeleteOpen = false;
    }

    public function discardHistoryBrief(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);

        if ($this->historyBriefId < 1) {
            return;
        }

        $brief = $this->ownedHistoryBrief(EncryptedId::encode($this->historyBriefId));

        if ($brief->status !== CaseAgentBriefStatus::Archived) {
            abort(403);
        }

        $this->authorize('delete', $brief);
        app(CaseAgentBriefRepository::class)->discard($brief);
        $this->historyDeleteOpen = false;
        $this->resetHistoryView();
        $this->loadHistoryItems();
        $this->notifySuccess('Previous brief removed from history. Request count is unchanged.');
    }

    public function refreshStatus(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);

        $brief = app(CaseAgentBriefRepository::class)->findOwnedForTherapist(
            $this->caseId,
            $this->therapistUserId(),
        );

        if (! $brief instanceof CaseAgentBrief) {
            $this->hydrateBrief();

            return;
        }

        $brief = app(CaseAgentBriefRepository::class)->expireStalePending($brief);
        $status = $brief->status instanceof CaseAgentBriefStatus
            ? $brief->status->value
            : (string) $brief->status;

        if ($status === CaseAgentBriefStatus::Pending->value) {
            $this->status = $status;
            $this->stepIndex = $this->sheetQuery()->stepIndex($brief);

            return;
        }

        $this->hydrateBrief();
    }

    public function render(): View
    {
        return view('filament.physio.patients.livewire.case-agent-brief-sheet');
    }

    private function assertOwnedCase(int $patientId, int $caseId): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->authorizePatientOwnership($patientId);

        $owned = app(CaseAgentCaseAccess::class)->find($patientId, $caseId, $this->therapistUserId());

        if ($owned === null) {
            abort(403);
        }

        $this->authorize('view', $owned->patient);
        $this->authorize('view', $owned->case);
        $this->caseClosed = CaseMutationGuard::isClosed($owned->case);
    }

    private function hydrateBrief(): void
    {
        $brief = app(CaseAgentBriefRepository::class)->findOwnedForTherapist(
            $this->caseId,
            $this->therapistUserId(),
        );

        if ($brief instanceof CaseAgentBrief) {
            $this->authorize('view', $brief);
        }

        $this->applyView($this->sheetQuery()->view(
            $this->caseId,
            $this->therapistUserId(),
            $this->caseClosed,
            $this->briefLocale,
        ));
    }

    private function applyView(CaseAgentBriefSheetView $view): void
    {
        $this->status = $view->status;
        $this->failedMessage = $view->failedMessage;
        $this->canGenerate = $view->canGenerate;
        $this->generateIdleLabel = $view->generateIdleLabel;
        $this->generateBusyLabel = $view->generateBusyLabel;
        $this->hasEnglish = $view->hasEnglish;
        $this->hasArabic = $view->hasArabic;
        $this->hasSnapshot = $view->hasSnapshot;
        $this->briefLocale = $view->briefLocale;
        $this->sections = $view->sections;
        $this->sectionsEn = $view->sectionsEn;
        $this->sectionsAr = $view->sectionsAr;
        $this->stepIndex = $view->stepIndex;
        $this->atLimit = $view->atLimit;
        $stayOnBrief = $view->status === CaseAgentBriefStatus::Pending->value
            || ($view->status === CaseAgentBriefStatus::Failed->value && $view->sections !== []);

        $this->sheetTab = $view->atLimit && ! $stayOnBrief
            ? 'history'
            : 'brief';
        $this->diffGroups = [];

        if ($this->sheetTab === 'history') {
            $this->loadHistoryItems();
        } else {
            $this->historyItems = [];
        }
    }

    private function loadHistoryItems(): void
    {
        $this->historyItems = $this->sheetQuery()->historyItems(
            $this->caseId,
            $this->therapistUserId(),
            $this->atLimit,
        );
    }

    private function historyItemIdAt(int $index): string
    {
        $encryptedId = $this->historyItems[$index]['id'] ?? null;

        if (! is_string($encryptedId) || $encryptedId === '') {
            abort(403);
        }

        return $encryptedId;
    }

    private function ownedHistoryBrief(string $encryptedId): CaseAgentBrief
    {
        $brief = app(CaseAgentBriefRepository::class)->findHistoryOwnedForTherapist(
            EncryptedId::decode($encryptedId),
            $this->caseId,
            $this->therapistUserId(),
        );

        if ($brief === null
            || app(CaseAgentCaseAccess::class)->find($this->patientId, $this->caseId, $this->therapistUserId()) === null) {
            abort(403);
        }

        return $brief;
    }

    private function resetDiffState(): void
    {
        $this->sheetTab = 'brief';
        $this->hasSnapshot = false;
        $this->diffGroups = [];
        $this->historyItems = [];
        $this->historyDeleteOpen = false;
        $this->resetHistoryView();
    }

    private function sheetQuery(): CaseAgentBriefSheetQuery
    {
        return app(CaseAgentBriefSheetQuery::class);
    }
}
