<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\CaseAgentBriefSheetView;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\Support\EncryptedId;

final class CaseAgentBriefSheetQuery
{
    public function __construct(
        private readonly CaseAgentBriefRepository $briefRepository,
        private readonly CaseAgentBriefUsageRepository $usageRepository,
        private readonly CaseAgentBriefParser $parser,
    ) {}

    public function view(
        int $caseId,
        int $actingTherapistId,
        bool $caseClosed,
        string $briefLocale,
        ?int $pendingStartedAt,
        int $stepCount,
        int $pendingStepSeconds,
    ): CaseAgentBriefSheetView {
        $usage = $this->usageRepository->snapshot($actingTherapistId);
        $hasRemaining = $usage->remaining > 0;
        $brief = $this->briefRepository->findOwnedForTherapist($caseId, $actingTherapistId);

        if ($brief === null) {
            return new CaseAgentBriefSheetView(
                status: 'idle',
                failedMessage: $hasRemaining ? '' : 'You have used all '.$usage->limit.' case brief requests.',
                canGenerate: ! $caseClosed && $hasRemaining,
                generateIdleLabel: 'Start',
                generateBusyLabel: 'Starting…',
                hasEnglish: false,
                hasArabic: false,
                hasSnapshot: false,
                briefLocale: 'en',
                sections: [],
                sectionsEn: [],
                sectionsAr: [],
                pendingStartedAt: null,
                stepIndex: 0,
            );
        }

        $brief = $this->briefRepository->expireStalePending($brief);
        $status = $brief->status instanceof CaseAgentBriefStatus
            ? $brief->status->value
            : (string) $brief->status;
        $localized = $this->parser->localizedFromStored($brief->brief_sections);
        $sectionsEn = $this->displayCards($localized['en']);
        $sectionsAr = $this->displayCards($localized['ar']);
        $hasEnglish = $sectionsEn !== [];
        $hasArabic = $sectionsAr !== [];
        $snapshot = is_array($brief->request_context) ? $brief->request_context : [];
        [$locale, $sections] = $this->localizedSections($briefLocale, $sectionsEn, $sectionsAr);
        $pending = $status === CaseAgentBriefStatus::Pending->value;
        $startedAt = $pending
            ? ($pendingStartedAt ?? $brief->created_at?->timestamp ?? now()->timestamp)
            : null;

        return new CaseAgentBriefSheetView(
            status: $status,
            failedMessage: (string) ($brief->failed_message ?? ''),
            canGenerate: ! $caseClosed && $hasRemaining && ! $pending,
            generateIdleLabel: $status === CaseAgentBriefStatus::Ready->value
                ? 'Regenerate'
                : ($status === CaseAgentBriefStatus::Failed->value ? 'Try again' : 'Start'),
            generateBusyLabel: $status === CaseAgentBriefStatus::Ready->value
                ? 'Regenerating…'
                : 'Starting…',
            hasEnglish: $hasEnglish,
            hasArabic: $hasArabic,
            hasSnapshot: $snapshot !== [],
            briefLocale: $locale,
            sections: $sections,
            sectionsEn: $sectionsEn,
            sectionsAr: $sectionsAr,
            pendingStartedAt: $startedAt,
            stepIndex: $pending
                ? $this->stepIndex($startedAt, $stepCount, $pendingStepSeconds)
                : 0,
        );
    }

    /**
     * @return list<array{id: string, when: string, preview: string}>
     */
    public function historyItems(int $caseId, int $actingTherapistId): array
    {
        $items = [];

        foreach ($this->briefRepository->listArchivedForTherapist($caseId, $actingTherapistId) as $brief) {
            $localized = $this->parser->localizedFromStored($brief->brief_sections);
            $cards = $localized['en'] !== [] ? $localized['en'] : $localized['ar'];
            $preview = trim((string) ($cards[0]['body'] ?? $cards[0]['heading'] ?? 'Previous brief'));

            $items[] = [
                'id' => EncryptedId::encode((int) $brief->id),
                'when' => $brief->created_at?->timezone((string) config('app.timezone'))->format('j M Y H:i') ?? '',
                'preview' => mb_strlen($preview) > 90 ? mb_substr($preview, 0, 87).'…' : $preview,
            ];
        }

        return $items;
    }

    /**
     * @return list<array{heading: string, body: string, lines: list<string>}>
     */
    public function historyCards(CaseAgentBrief $brief): array
    {
        $localized = $this->parser->localizedFromStored($brief->brief_sections);
        $cards = $localized['en'] !== [] ? $localized['en'] : $localized['ar'];

        return $this->displayCards($cards);
    }

    public function stepIndex(?int $startedAt, int $stepCount, int $pendingStepSeconds): int
    {
        $last = $stepCount - 1;

        if ($last < 1 || $startedAt === null || $pendingStepSeconds < 1) {
            return 0;
        }

        return min($last, intdiv(max(0, now()->timestamp - $startedAt), $pendingStepSeconds));
    }

    /**
     * @param  list<array{heading: string, body: string}>  $cards
     * @return list<array{heading: string, body: string, lines: list<string>}>
     */
    public function displayCards(array $cards): array
    {
        return array_map(fn (array $card): array => [
            'heading' => $card['heading'],
            'body' => $card['body'],
            'lines' => $this->parser->linesFromBody($card['body']),
        ], $cards);
    }

    /**
     * @param  list<array{heading: string, body: string, lines: list<string>}>  $sectionsEn
     * @param  list<array{heading: string, body: string, lines: list<string>}>  $sectionsAr
     * @return array{0: string, 1: list<array{heading: string, body: string, lines: list<string>}>}
     */
    private function localizedSections(string $briefLocale, array $sectionsEn, array $sectionsAr): array
    {
        if ($briefLocale === 'ar' && $sectionsAr !== []) {
            return ['ar', $sectionsAr];
        }

        if ($sectionsEn !== []) {
            return ['en', $sectionsEn];
        }

        if ($sectionsAr !== []) {
            return ['ar', $sectionsAr];
        }

        return ['en', []];
    }
}
