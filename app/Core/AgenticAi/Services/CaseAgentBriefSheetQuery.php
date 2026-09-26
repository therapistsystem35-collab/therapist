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
    ): CaseAgentBriefSheetView {
        $usage = $this->usageRepository->snapshot($actingTherapistId);
        $hasRemaining = $usage->enabled && $usage->remaining > 0;
        $brief = $this->briefRepository->findOwnedForTherapist($caseId, $actingTherapistId);

        if ($brief === null) {
            return new CaseAgentBriefSheetView(
                status: 'idle',
                failedMessage: $usage->enabled && ! $hasRemaining
                    ? 'You have used all '.$usage->limit.' case brief requests.'
                    : '',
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
                stepIndex: 0,
                atLimit: $usage->enabled && ! $hasRemaining,
            );
        }

        $brief = $this->briefRepository->expireStalePending($brief);
        $status = $brief->status instanceof CaseAgentBriefStatus
            ? $brief->status->value
            : (string) $brief->status;
        $localized = $this->parser->localizedFromStored($brief->brief_sections);
        $sectionsEn = $this->displayCards($localized['en']);
        $sectionsAr = $this->displayCards($localized['ar']);
        $hasSnapshot = (bool) $brief->has_request_context;
        $showingLastGood = false;

        if (
            $status === CaseAgentBriefStatus::Failed->value
            && $sectionsEn === []
            && $sectionsAr === []
        ) {
            $fallback = $this->briefRepository->findLatestArchivedForTherapist($caseId, $actingTherapistId);

            if ($fallback !== null) {
                $localized = $this->parser->localizedFromStored($fallback->brief_sections);
                $sectionsEn = $this->displayCards($localized['en']);
                $sectionsAr = $this->displayCards($localized['ar']);
                $hasSnapshot = (bool) $fallback->has_request_context;
                $showingLastGood = $sectionsEn !== [] || $sectionsAr !== [];
            }
        }

        $hasEnglish = $sectionsEn !== [];
        $hasArabic = $sectionsAr !== [];
        [$locale, $sections] = $this->localizedSections($briefLocale, $sectionsEn, $sectionsAr);
        $pending = $status === CaseAgentBriefStatus::Pending->value;

        return new CaseAgentBriefSheetView(
            status: $status,
            failedMessage: $showingLastGood
                ? ''
                : (string) ($brief->failed_message ?? ''),
            canGenerate: ! $caseClosed && $hasRemaining && ! $pending,
            generateIdleLabel: $status === CaseAgentBriefStatus::Ready->value
                ? 'Regenerate'
                : ($status === CaseAgentBriefStatus::Failed->value ? 'Try again' : 'Start'),
            generateBusyLabel: $status === CaseAgentBriefStatus::Ready->value
                ? 'Regenerating…'
                : ($status === CaseAgentBriefStatus::Failed->value ? 'Trying…' : 'Starting…'),
            hasEnglish: $hasEnglish,
            hasArabic: $hasArabic,
            hasSnapshot: $hasSnapshot,
            briefLocale: $locale,
            sections: $sections,
            sectionsEn: $sectionsEn,
            sectionsAr: $sectionsAr,
            stepIndex: $pending ? $this->stepIndex($brief) : 0,
            atLimit: $usage->enabled && ! $hasRemaining,
        );
    }

    /**
     * @return list<array{id: string, when: string, preview: string, canDelete: bool}>
     */
    public function historyItems(int $caseId, int $actingTherapistId, bool $includeCurrent = false): array
    {
        $items = [];

        foreach ($this->briefRepository->listHistoryForTherapist($caseId, $actingTherapistId, $includeCurrent) as $brief) {
            $preview = trim((string) $brief->preview);
            $status = $brief->status instanceof CaseAgentBriefStatus
                ? $brief->status
                : CaseAgentBriefStatus::tryFrom((string) $brief->status);

            $items[] = [
                'id' => EncryptedId::encode((int) $brief->id),
                'when' => $brief->created_at?->timezone((string) config('app.timezone'))->format('j M Y H:i') ?? '',
                'preview' => $preview !== '' ? $preview : ($status === CaseAgentBriefStatus::Ready ? 'Latest brief' : 'Previous brief'),
                'canDelete' => $status === CaseAgentBriefStatus::Archived,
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

    public function stepIndex(CaseAgentBrief $brief): int
    {
        return max(0, min(5, (int) ($brief->step_index ?? 0)));
    }

    /**
     * @param  list<array{heading: string, body: string}>  $cards
     * @return list<array{heading: string, body: string, lines: list<string>}>
     */
    private function displayCards(array $cards): array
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
