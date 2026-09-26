<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Livewire;

use App\Core\AgenticAi\Actions\LoadCaseAgentContextAction;
use App\Core\AgenticAi\Actions\QueueCaseAgentBriefAction;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitReachedException;
use App\Core\AgenticAi\Exceptions\CaseAgentContextUnavailableException;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\AgenticAi\Services\CaseAgentBriefParser;
use App\Core\AgenticAi\Services\CaseAgentContextDiffService;
use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\AuthorizesPhysioPatientAccess;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Users\Models\User;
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

    public string $status = 'idle';

    public string $failedMessage = '';

    public string $generateIdleLabel = 'Start';

    public string $generateBusyLabel = 'Starting…';

    public const PENDING_STEP_SECONDS = 2;

    public int $stepIndex = 0;

    public ?int $pendingStartedAt = null;

    /** @var list<string> */
    public array $pendingSteps = [
        'Reviewing the case',
        'Selecting clinical references',
        'Loading knowledge',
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

    /** @var list<array{id: string, when: string, safety: string, preview: string}> */
    public array $historyItems = [];

    #[Locked]
    public int $historyBriefId = 0;

    public string $historyWhen = '';

    public string $historySafety = '';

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
        } catch (CaseAgentBriefLimitReachedException|CaseAgentBriefCannotGenerateException $exception) {
            $this->failedMessage = $exception->getMessage();
            $this->hydrateBrief();
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->briefLocale = 'en';
        $this->pendingStartedAt = now()->timestamp;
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

        $user = auth()->user();

        if ($user instanceof User) {
            $this->authorize('view', $brief);
        }

        $snapshot = is_array($brief->request_context) ? $brief->request_context : [];
        $this->hasSnapshot = $snapshot !== [];

        if ($snapshot === []) {
            $this->diffGroups = [];

            return;
        }

        try {
            $live = app(LoadCaseAgentContextAction::class)->execute(new LoadCaseAgentContextData(
                patientId: $this->patientId,
                caseId: $this->caseId,
                actingTherapistId: $this->therapistUserId(),
            ));
        } catch (CaseAgentContextUnavailableException) {
            $this->diffGroups = [];
            $this->notifyError('The case could not be loaded for comparison.');

            return;
        }

        $this->diffGroups = app(CaseAgentContextDiffService::class)
            ->groupedChanges(app(CaseAgentContextDiffService::class)->diff($snapshot, $live));
    }

    public function showHistory(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);
        $this->sheetTab = 'history';
        $this->historyItems = $this->historySummaries();
    }

    public function openHistoryAt(int $index): void
    {
        $this->openHistoryBrief($this->historyItemIdAt($index));
    }

    public function askDiscardHistoryAt(int $index): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);

        $brief = $this->ownedArchivedBrief($this->historyItemIdAt($index));
        $this->authorize('delete', $brief);

        $this->historyBriefId = (int) $brief->id;
        $this->historyWhen = $brief->created_at?->timezone((string) config('app.timezone'))->format('j M Y H:i') ?? '';
        $this->historyViewOpen = false;
        $this->historyDeleteOpen = true;
    }

    public function openHistoryBrief(string $encryptedId): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);

        $brief = $this->ownedArchivedBrief($encryptedId);
        $this->authorize('view', $brief);

        $localized = app(CaseAgentBriefParser::class)->localizedFromStored($brief->brief_sections);
        $cards = $localized['en'] !== [] ? $localized['en'] : $localized['ar'];

        $this->historyBriefId = (int) $brief->id;
        $this->historyWhen = $brief->created_at?->timezone((string) config('app.timezone'))->format('j M Y H:i') ?? '';
        $this->historySafety = (string) ($brief->safety_attention ?? 'none');
        $this->historySections = $this->displayCards($cards);
        $this->historyDeleteOpen = false;
        $this->historyViewOpen = true;
    }

    public function resetHistoryView(): void
    {
        $this->assertOwnedCase($this->patientId, $this->caseId);
        $this->historyBriefId = 0;
        $this->historyWhen = '';
        $this->historySafety = '';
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

        $brief = app(CaseAgentBriefRepository::class)->findById($this->historyBriefId);

        if (! $brief instanceof CaseAgentBrief
            || (int) $brief->injury_id !== $this->caseId
            || (int) $brief->therapist_id !== $this->therapistUserId()
            || $brief->status !== CaseAgentBriefStatus::Archived) {
            abort(403);
        }

        $this->authorize('delete', $brief);
        app(CaseAgentBriefRepository::class)->discard($brief);
        $this->historyDeleteOpen = false;
        $this->resetHistoryView();
        $this->historyItems = $this->historySummaries();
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
            $this->stepIndex = $this->stepForPending($brief);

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

        $patient = $this->ownedPatient($patientId);

        if ($patient === null) {
            abort(403);
        }

        $this->authorize('view', $patient);

        $case = app(InjuryService::class)->findOwnedCaseForTherapist(
            $caseId,
            (int) $patient->user_id,
            $this->therapistUserId(),
        );

        if ($case === null) {
            abort(403);
        }

        $this->authorize('view', $case);
        $this->caseClosed = CaseMutationGuard::isClosed($case);
    }

    private function ownedPatient(int $patientId): ?Patient
    {
        return app(PatientService::class)->findForTherapist(
            $patientId,
            $this->therapistUserId(),
        );
    }

    private function hydrateBrief(): void
    {
        $usage = app(CaseAgentBriefUsageRepository::class)->snapshot($this->therapistUserId());
        $hasRemaining = $usage->remaining > 0;

        $brief = app(CaseAgentBriefRepository::class)->findOwnedForTherapist(
            $this->caseId,
            $this->therapistUserId(),
        );

        if ($brief === null) {
            $this->status = 'idle';
            $this->sections = [];
            $this->sectionsEn = [];
            $this->sectionsAr = [];
            $this->hasEnglish = false;
            $this->hasArabic = false;
            $this->briefLocale = 'en';
            $this->pendingStartedAt = null;
            $this->resetDiffState();
            $this->failedMessage = $hasRemaining
                ? ''
                : 'You have used all '.$usage->limit.' case brief requests.';
            $this->canGenerate = ! $this->caseClosed && $hasRemaining;
            $this->generateIdleLabel = 'Start';
            $this->generateBusyLabel = 'Starting…';

            return;
        }

        $user = auth()->user();

        if ($user instanceof User) {
            $this->authorize('view', $brief);
        }

        $brief = app(CaseAgentBriefRepository::class)->expireStalePending($brief);

        $this->status = $brief->status instanceof CaseAgentBriefStatus
            ? $brief->status->value
            : (string) $brief->status;
        $this->failedMessage = (string) ($brief->failed_message ?? '');
        $localized = app(CaseAgentBriefParser::class)->localizedFromStored($brief->brief_sections);
        $this->sectionsEn = $this->displayCards($localized['en']);
        $this->sectionsAr = $this->displayCards($localized['ar']);
        $this->hasEnglish = $this->sectionsEn !== [];
        $this->hasArabic = $this->sectionsAr !== [];
        $snapshot = is_array($brief->request_context) ? $brief->request_context : [];
        $this->hasSnapshot = $snapshot !== [];
        $this->sheetTab = 'brief';
        $this->diffGroups = [];
        $this->applyLocalizedSections();
        if ($this->status === CaseAgentBriefStatus::Pending->value) {
            $this->pendingStartedAt ??= $brief->created_at?->timestamp ?? now()->timestamp;
            $this->stepIndex = $this->stepForPending($brief);
        } else {
            $this->pendingStartedAt = null;
            $this->stepIndex = 0;
        }
        $this->canGenerate = ! $this->caseClosed
            && $hasRemaining
            && $this->status !== CaseAgentBriefStatus::Pending->value;
        $this->generateIdleLabel = $this->status === CaseAgentBriefStatus::Ready->value
            ? 'Regenerate'
            : ($this->status === CaseAgentBriefStatus::Failed->value ? 'Try again' : 'Start');
        $this->generateBusyLabel = $this->status === CaseAgentBriefStatus::Ready->value
            ? 'Regenerating…'
            : 'Starting…';
    }

    private function applyLocalizedSections(): void
    {
        if ($this->briefLocale === 'ar' && $this->hasArabic) {
            $this->sections = $this->sectionsAr;

            return;
        }

        if ($this->hasEnglish) {
            $this->briefLocale = 'en';
            $this->sections = $this->sectionsEn;

            return;
        }

        if ($this->hasArabic) {
            $this->briefLocale = 'ar';
            $this->sections = $this->sectionsAr;

            return;
        }

        $this->briefLocale = 'en';
        $this->sections = [];
    }

    private function stepForPending(CaseAgentBrief $brief): int
    {
        $last = count($this->pendingSteps) - 1;

        if ($last < 1) {
            return 0;
        }

        $startedAt = $this->pendingStartedAt
            ?? $brief->created_at?->timestamp
            ?? $brief->updated_at?->timestamp;

        if ($startedAt === null) {
            return 0;
        }

        $elapsed = max(0, now()->timestamp - $startedAt);

        return min($last, intdiv($elapsed, self::PENDING_STEP_SECONDS));
    }

    /**
     * @return list<array{id: string, when: string, safety: string, preview: string}>
     */
    private function historySummaries(): array
    {
        $items = [];

        foreach (app(CaseAgentBriefRepository::class)->listArchivedForTherapist(
            $this->caseId,
            $this->therapistUserId(),
        ) as $brief) {
            $localized = app(CaseAgentBriefParser::class)->localizedFromStored($brief->brief_sections);
            $cards = $localized['en'] !== [] ? $localized['en'] : $localized['ar'];
            $preview = trim((string) ($cards[0]['body'] ?? $cards[0]['heading'] ?? 'Previous brief'));

            $items[] = [
                'id' => EncryptedId::encode((int) $brief->id),
                'when' => $brief->created_at?->timezone((string) config('app.timezone'))->format('j M Y H:i') ?? '',
                'safety' => (string) ($brief->safety_attention ?? 'none'),
                'preview' => mb_strlen($preview) > 90 ? mb_substr($preview, 0, 87).'…' : $preview,
            ];
        }

        return $items;
    }

    private function historyItemIdAt(int $index): string
    {
        $encryptedId = $this->historyItems[$index]['id'] ?? null;

        if (! is_string($encryptedId) || $encryptedId === '') {
            abort(403);
        }

        return $encryptedId;
    }

    private function ownedArchivedBrief(string $encryptedId): CaseAgentBrief
    {
        $brief = app(CaseAgentBriefRepository::class)->findById(EncryptedId::decode($encryptedId));

        if (! $brief instanceof CaseAgentBrief
            || (int) $brief->injury_id !== $this->caseId
            || (int) $brief->therapist_id !== $this->therapistUserId()
            || $brief->status !== CaseAgentBriefStatus::Archived) {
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

    /**
     * @param  list<array{heading: string, body: string}>  $cards
     * @return list<array{heading: string, body: string, lines: list<string>}>
     */
    private function displayCards(array $cards): array
    {
        $parser = app(CaseAgentBriefParser::class);

        return array_map(static fn (array $card): array => [
            'heading' => $card['heading'],
            'body' => $card['body'],
            'lines' => $parser->linesFromBody($card['body']),
        ], $cards);
    }

}
