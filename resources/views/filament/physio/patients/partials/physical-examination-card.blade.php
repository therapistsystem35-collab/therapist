@once
@push('styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/physical-examination-card.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/physical-examination-card.css')) }}">
@endpush
@endonce
@php
    $examJoints = ['neck' => 'Neck', 'shoulder' => 'Shoulder', 'elbow' => 'Elbow', 'wrist' => 'Wrist', 'hip' => 'Hip', 'knee' => 'Knee', 'ankle' => 'Ankle'];
    $examMuscles = ['deltoid' => 'Deltoid', 'bicep' => 'Bicep', 'tricep' => 'Tricep', 'hamstring' => 'Hamstring', 'quadricep' => 'Quadricep', 'gastroc' => 'Gastroc.', 'abd' => 'ABD'];
    $isCaseClosed = ($case->status ?? null) === 'closed';

    $inspFilled = filled($examInspection) || filled($examPalpation);
    $romFilled = collect($romData)->contains(fn ($sides) => filled($sides['left'] ?? '') || filled($sides['right'] ?? ''))
        || collect($strengthData)->contains(fn ($sides) => filled($sides['left'] ?? '') || filled($sides['right'] ?? ''));
    $painFilled = $examPainLevel !== null
        || filled($examMedicationsForProblem)
        || filled($examFunctionalLimitations)
        || filled($examSensoryMotorReflexes)
        || filled($examErgoGait);
@endphp
<div class="pex-card" wire:key="physical-exam-card-{{ $caseId }}">
    <div class="pex-card__head">
        <p class="pcd-section-label">Physical Examination</p>
        <div class="pex-card__head-actions">
            @unless ($isCaseClosed)
            @if ($editingExamTab !== null)
                <button type="button" class="pcd-btn pcd-btn--ghost" wire:click="cancelExamEdit">Cancel</button>
                <button type="button" class="pcd-btn pcd-btn--primary-sm" wire:click="savePhysicalExamination" wire:loading.attr="disabled" wire:target="savePhysicalExamination">
                    <span wire:loading.remove wire:target="savePhysicalExamination" class="pcd-btn__inline">
                        <x-physio.icon name="check" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">Save examination</span>
                    </span>
                    <span wire:loading wire:target="savePhysicalExamination">Saving…</span>
                </button>
            @else
                <button type="button" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit" wire:click="openExamEdit">
                    <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Edit examination</span>
                </button>
            @endif
            @endunless
        </div>
    </div>

    <div style="padding:14px 24px 0;">
        <div class="cd-exam-step-label">
            <x-physio.icon name="numbered-circle" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
            Complete this examination first — then write the diagnosis in Case Info above.
        </div>
    </div>

    <div class="pex-tabs">
        <button type="button" class="pex-tab {{ $activeExamTab === 'inspection' ? 'active' : '' }} {{ $inspFilled ? 'filled' : '' }}" wire:click="switchExamTab('inspection')">
            <span class="pex-tab-dot"></span>
            Inspection &amp; Palpation
        </button>
        <button type="button" class="pex-tab {{ $activeExamTab === 'rom' ? 'active' : '' }} {{ $romFilled ? 'filled' : '' }}" wire:click="switchExamTab('rom')">
            <span class="pex-tab-dot"></span>
            ROM &amp; Strength
        </button>
        <button type="button" class="pex-tab {{ $activeExamTab === 'pain' ? 'active' : '' }} {{ $painFilled ? 'filled' : '' }}" wire:click="switchExamTab('pain')">
            <span class="pex-tab-dot"></span>
            Pain Assessment
        </button>
    </div>

    @if ($activeExamTab === 'inspection')
        <div class="pex-panel">
            <div class="pex-grid-2">
                <div>
                    <p class="pex-field-label">Inspection</p>
                    @if ($editingExamTab === 'inspection')
                        <textarea wire:model.live.debounce.800ms="examInspection" class="pex-inp pex-textarea" rows="5" placeholder="Visual observations — posture, swelling, deformity, skin colour…"></textarea>
                    @else
                        <p class="{{ blank($examInspection) ? 'pex-field-empty' : 'pex-field-value' }}">{{ blank($examInspection) ? '—' : $examInspection }}</p>
                    @endif
                </div>
                <div>
                    <p class="pex-field-label">Palpation</p>
                    @if ($editingExamTab === 'inspection')
                        <textarea wire:model.live.debounce.800ms="examPalpation" class="pex-inp pex-textarea" rows="5" placeholder="Tenderness, temperature, muscle tone, crepitus…"></textarea>
                    @else
                        <p class="{{ blank($examPalpation) ? 'pex-field-empty' : 'pex-field-value' }}">{{ blank($examPalpation) ? '—' : $examPalpation }}</p>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @if ($activeExamTab === 'rom')
        <div class="pex-panel">
            <div class="pex-grid-2">
                <div>
                    <p class="pex-field-label" style="margin-bottom:10px;">R.O.M. — Range of Motion</p>
                    <table class="pex-tbl">
                        <thead>
                            <tr>
                                <th>Joint</th>
                                <th>Left</th>
                                <th>Right</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($examJoints as $key => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td>
                                        @if ($editingExamTab === 'rom')
                                            <input type="number" wire:model.live.debounce.600ms="romData.{{ $key }}.left" class="pex-tbl-inp" min="0" max="360" placeholder="°">
                                        @else
                                            <span class="{{ blank($romData[$key]['left'] ?? '') ? 'pex-field-empty' : '' }}">
                                                {{ blank($romData[$key]['left'] ?? '') ? '—' : $romData[$key]['left'].'°' }}
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($editingExamTab === 'rom')
                                            <input type="number" wire:model.live.debounce.600ms="romData.{{ $key }}.right" class="pex-tbl-inp" min="0" max="360" placeholder="°">
                                        @else
                                            <span class="{{ blank($romData[$key]['right'] ?? '') ? 'pex-field-empty' : '' }}">
                                                {{ blank($romData[$key]['right'] ?? '') ? '—' : $romData[$key]['right'].'°' }}
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>
                    <p class="pex-field-label" style="margin-bottom:10px;">Muscle Strength — / 5</p>
                    <table class="pex-tbl">
                        <thead>
                            <tr>
                                <th>Muscle</th>
                                <th>Left</th>
                                <th>Right</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($examMuscles as $key => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td>
                                        @if ($editingExamTab === 'rom')
                                            <input type="number" wire:model.live.debounce.600ms="strengthData.{{ $key }}.left" class="pex-tbl-inp" min="0" max="5" placeholder="/5">
                                        @else
                                            <span class="{{ blank($strengthData[$key]['left'] ?? '') ? 'pex-field-empty' : '' }}">
                                                {{ blank($strengthData[$key]['left'] ?? '') ? '—' : $strengthData[$key]['left'].'/5' }}
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($editingExamTab === 'rom')
                                            <input type="number" wire:model.live.debounce.600ms="strengthData.{{ $key }}.right" class="pex-tbl-inp" min="0" max="5" placeholder="/5">
                                        @else
                                            <span class="{{ blank($strengthData[$key]['right'] ?? '') ? 'pex-field-empty' : '' }}">
                                                {{ blank($strengthData[$key]['right'] ?? '') ? '—' : $strengthData[$key]['right'].'/5' }}
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    @if ($activeExamTab === 'pain')
        <div class="pex-panel">
            <div style="margin-bottom:22px;">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;flex-wrap:wrap;gap:6px;">
                    <p class="pex-field-label" style="margin:0;">Worst pain level — past couple of days</p>
                    @if ($examPainLevel !== null)
                        <span style="font-size:15px;font-weight:700;color:#111827;">{{ $examPainLevel }} / 10</span>
                    @else
                        <span style="font-size:13px;color:#9CA3AF;">Not rated</span>
                    @endif
                </div>
                <div class="pex-scale">
                    @for ($i = 0; $i <= 10; $i++)
                        <div class="pex-scale-cell">
                            <button
                                type="button"
                                class="pex-scale-num"
                                style="background:{{ $i <= 3 ? '#d1fae5' : ($i <= 6 ? '#fef3c7' : '#fee2e2') }};
                                       color:{{ $i <= 3 ? '#065f46' : ($i <= 6 ? '#92400e' : '#991b1b') }};
                                       opacity:{{ $examPainLevel === $i ? '1' : '0.35' }};"
                                @if ($editingExamTab === 'pain') wire:click="setExamPainLevel({{ $i }})" @else disabled @endif
                            >{{ $i }}</button>
                            @if ($i === 0)
                                <span class="pex-scale-lbl">None</span>
                            @elseif ($i === 5)
                                <span class="pex-scale-lbl">Moderate</span>
                            @elseif ($i === 10)
                                <span class="pex-scale-lbl">Worst</span>
                            @else
                                <span class="pex-scale-lbl" style="opacity:0;">&nbsp;</span>
                            @endif
                        </div>
                    @endfor
                </div>
                @if ($editingExamTab === 'pain')
                    <input type="range" wire:model.live="examPainLevel" min="0" max="10" step="1" style="width:100%;margin-top:10px;accent-color:#1d4ed8;">
                @endif
            </div>

            <div class="cd-pain-ref-note">
                <x-physio.icon name="info-circle" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                Cause and onset date are recorded in Case Info above.
            </div>

            <div class="pex-grid-2">
                <div>
                    <p class="pex-field-label">Medications for this problem?</p>
                    @if ($editingExamTab === 'pain')
                        <input type="text" wire:model.live.debounce.600ms="examMedicationsForProblem" class="pex-inp" placeholder="List medications or 'None'">
                    @else
                        <p class="{{ blank($examMedicationsForProblem) ? 'pex-field-empty' : 'pex-field-value' }}">{{ blank($examMedicationsForProblem) ? '—' : $examMedicationsForProblem }}</p>
                    @endif
                </div>
                <div>
                    <p class="pex-field-label">Unable to perform any function?</p>
                    @if ($editingExamTab === 'pain')
                        <input type="text" wire:model.live.debounce.600ms="examFunctionalLimitations" class="pex-inp" placeholder="Describe functional limitations…">
                    @else
                        <p class="{{ blank($examFunctionalLimitations) ? 'pex-field-empty' : 'pex-field-value' }}">{{ blank($examFunctionalLimitations) ? '—' : $examFunctionalLimitations }}</p>
                    @endif
                </div>
                <div>
                    <p class="pex-field-label">Sensory &amp; motor reflexes</p>
                    @if ($editingExamTab === 'pain')
                        <input type="text" wire:model.live.debounce.600ms="examSensoryMotorReflexes" class="pex-inp" placeholder="e.g. Normal, Diminished L bicep…">
                    @else
                        <p class="{{ blank($examSensoryMotorReflexes) ? 'pex-field-empty' : 'pex-field-value' }}">{{ blank($examSensoryMotorReflexes) ? '—' : $examSensoryMotorReflexes }}</p>
                    @endif
                </div>
                <div>
                    <p class="pex-field-label">Ergo &amp; gait</p>
                    @if ($editingExamTab === 'pain')
                        <input type="text" wire:model.live.debounce.600ms="examErgoGait" class="pex-inp" placeholder="e.g. Antalgic gait, forward head posture…">
                    @else
                        <p class="{{ blank($examErgoGait) ? 'pex-field-empty' : 'pex-field-value' }}">{{ blank($examErgoGait) ? '—' : $examErgoGait }}</p>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
