<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Core\AgenticAi\DTO\CaseAgentBriefSheetView;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The case brief sheet: status, the brief sections, the generate button, usage and older briefs.
 *
 * @property CaseAgentBriefSheetView $resource
 */
final class CaseBriefResource extends JsonResource
{
    /**
     * @param  list<array{id: string, when: string, preview: string, canDelete: bool}>  $history
     */
    public function __construct(
        CaseAgentBriefSheetView $view,
        private readonly CaseBriefUsageResource $usage,
        private readonly array $history,
    ) {
        parent::__construct($view);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $view = $this->resource;

        return [
            'status' => $view->status,
            'failed_message' => $view->failedMessage,
            'can_generate' => $view->canGenerate,
            'generate_label' => $view->generateIdleLabel,
            'generate_busy_label' => $view->generateBusyLabel,
            'has_english' => $view->hasEnglish,
            'has_arabic' => $view->hasArabic,
            'sections_en' => $view->sectionsEn,
            'sections_ar' => $view->sectionsAr,
            'step_index' => $view->stepIndex,
            'at_limit' => $view->atLimit,
            'usage' => $this->usage->resolve($request),
            'history' => $this->history,
        ];
    }
}
