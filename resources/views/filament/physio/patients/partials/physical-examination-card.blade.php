@once
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/physical-examination-card.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/physical-examination-card.css')) }}">
@endonce
@php
    $examJoints = ['neck' => 'Neck', 'shoulder' => 'Shoulder', 'elbow' => 'Elbow', 'wrist' => 'Wrist', 'hip' => 'Hip', 'knee' => 'Knee', 'ankle' => 'Ankle'];
    $examMuscles = ['deltoid' => 'Deltoid', 'bicep' => 'Bicep', 'tricep' => 'Tricep', 'hamstring' => 'Hamstring', 'quadricep' => 'Quadricep', 'gastroc' => 'Gastroc.', 'abd' => 'ABD'];
    $allImpairments = \App\Filament\Physio\Patients\Concerns\ManagesPhysicalExamination::physicalExamImpairmentOptions();

    $impCount = count($selectedImpairments);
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
    <div style="display:flex;justify-content:space-between;align-items:center;padding:16px 24px;border-bottom:1px solid #f3f4f6;flex-wrap:wrap;gap:8px;">
        <p style="font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#9ca3af;margin:0;">Physical Examination</p>
        <div style="display:flex;align-items:center;gap:8px;">
            @if ($editingExamTab !== null)
                <button type="button" class="pex-btn-secondary" wire:click="cancelExamEdit">Cancel</button>
                <button type="button" class="pex-btn-primary" wire:click="savePhysicalExamination" wire:loading.attr="disabled" wire:target="savePhysicalExamination">
                    <span wire:loading.remove wire:target="savePhysicalExamination"><i class="ti ti-check" style="font-size:12px;"></i> Save examination</span>
                    <span wire:loading wire:target="savePhysicalExamination">Saving…</span>
                </button>
            @else
                <button type="button" class="pex-edit-btn" wire:click="openExamEdit">
                    <i class="ti ti-pencil" style="font-size:12px;"></i> Edit
                </button>
            @endif
        </div>
    </div>

    <div style="padding:14px 24px 0;">
        <div class="cd-exam-step-label">
            <i class="ti ti-circle-1-filled" aria-hidden="true"></i>
            Complete this examination first — then write the diagnosis in Case Info below.
        </div>
    </div>

    <div class="pex-tabs">
        <button type="button" class="pex-tab {{ $activeExamTab === 'impairments' ? 'active' : '' }} {{ $impCount > 0 ? 'filled' : '' }}" wire:click="switchExamTab('impairments')">
            <span class="pex-tab-dot"></span>
            Impairments
            @if ($impCount > 0)
                <span style="font-size:10px;background:#eff6ff;color:#1d4ed8;border-radius:99px;padding:1px 6px;">({{ $impCount }})</span>
            @endif
        </button>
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

    @if ($activeExamTab === 'impairments')
        <div class="pex-panel">
            <p style="font-size:12px;color:#6b7280;margin:0 0 14px;line-height:1.5;">Check all areas being examined in this case.</p>
            <div class="cd-impairment-pills">
                @foreach ($allImpairments as $item)
                    @php $isSelected = in_array($item, $selectedImpairments, true); @endphp
                    <button
                        type="button"
                        wire:click="toggleImpairment(@js($item))"
                        class="cd-impairment-pill {{ $isSelected ? 'cd-impairment-pill--selected' : '' }}"
                        @disabled($editingExamTab !== 'impairments')
                    >
                        @if ($isSelected)
                            <i class="ti ti-check" style="font-size:11px;margin-right:3px;"></i>
                        @endif
                        {{ $item }}
                    </button>
                @endforeach
            </div>
            <p class="cd-impairment-count">
                {{ $impCount }} area{{ $impCount !== 1 ? 's' : '' }} selected
            </p>
        </div>
    @endif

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
                <i class="ti ti-info-circle" aria-hidden="true"></i>
                Cause and onset date are recorded in Case Info below.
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
