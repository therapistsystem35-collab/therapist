<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Therapists\Requests\TherapistCaseTabsRules;
use App\Domains\Therapists\Services\TherapistUiPreferenceService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Cases\CaseTabLayoutData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET / PUT /api/physio/case-tabs — the case page's Customize layout: the tabs this therapist switched off.
 * Every tab shows until switched off; Overview always shows. Both answer `{ data: { hidden: string[] } }`.
 */
final class PhysioCaseTabsController
{
    public function __construct(private readonly TherapistUiPreferenceService $preferences) {}

    public function show(): JsonResponse
    {
        $hidden = $this->preferences->hiddenCaseTabs((int) PhysioRecords::therapist()->id);

        return new JsonResponse(['data' => new CaseTabLayoutData($hidden)]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var array{hidden: array<array-key, mixed>} $validated */
        $validated = $request->validate(TherapistCaseTabsRules::rules());
        $hidden = $this->preferences->updateHiddenCaseTabs((int) PhysioRecords::therapist()->id, $validated['hidden']);

        return new JsonResponse(['data' => new CaseTabLayoutData($hidden)]);
    }
}
