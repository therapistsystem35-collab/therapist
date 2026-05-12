@php
    use Illuminate\Support\Str;

    $patient = $this->patient;
    $case = $this->case;
@endphp

@if ($patient && $case)
    @php
        $sessions = $case->workoutSessions->sortByDesc('session_date')->values();
        $documents = $case->documents->sortByDesc('created_at')->values();
        $physicalAssessment = $case->physicalAssessments->sortByDesc('updated_at')->first();
        $lifestyle = $case->lifestyles->sortByDesc('updated_at')->first();
        $psychological = $case->psychologicalRecords->sortByDesc('updated_at')->first();
    @endphp

    <link
        href="{{ asset('css/filament/Physio/Patient/patientCase.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCase.css')) }}"
        rel="stylesheet"
    >
    <link
        href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/patients.css')) }}"
        rel="stylesheet"
    >

    <div class="physio-case-detail-wrap fi-not-prose">
        <nav class="physio-case-breadcrumb text-sm text-gray-500 mb-4" aria-label="Breadcrumb">
            <a href="{{ route(\App\Filament\Physio\Pages\PatientsList::getRouteName()) }}" class="text-blue-600 hover:text-blue-800">Patients</a>
            <span class="mx-2">→</span>
            <a href="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(['patient_id' => $patient->id], panel: 'physio') }}" class="text-blue-600 hover:text-blue-800">{{ $patient->fullName() }}</a>
            <span class="mx-2">→</span>
            <span class="text-gray-700 font-medium">{{ $case->title ?: 'Case' }}</span>
        </nav>

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 mb-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        @if ($case->status === 'active')
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span> Active
                            </span>
                        @elseif ($case->status === 'on_hold')
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-yellow-50 px-2.5 py-0.5 text-xs font-medium text-yellow-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-yellow-500"></span> On Hold
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-500">
                                <span class="h-1.5 w-1.5 rounded-full bg-gray-300"></span> Closed
                            </span>
                        @endif

                        @if ($case->severity === 'severe')
                            <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700">Severe</span>
                        @elseif ($case->severity === 'moderate')
                            <span class="inline-flex items-center rounded-full bg-yellow-50 px-2.5 py-0.5 text-xs font-medium text-yellow-700">Moderate</span>
                        @elseif ($case->severity === 'mild')
                            <span class="inline-flex items-center rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700">Mild</span>
                        @endif

                        @if ($case->body_area)
                            <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700">{{ $case->body_area }}</span>
                        @endif
                    </div>
                    <h1 class="text-2xl font-bold text-gray-900">{{ $case->title ?: 'Untitled case' }}</h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Started {{ $case->injury_date?->format('M d, Y') ?? '—' }}
                        @if ($case->end_date)
                            · Closed {{ $case->end_date->format('M d, Y') }}
                        @else
                            · Ongoing
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3 shrink-0">
                    <button type="button" wire:click="editCaseInfo" class="physio-case-btn physio-case-btn--muted">Edit Case</button>
                    @if ($case->status === 'active')
                        <button type="button" wire:click="closeCase" class="physio-case-btn physio-case-btn--danger-outline">Close Case</button>
                    @else
                        <button type="button" wire:click="reopenCase" class="physio-case-btn physio-case-btn--success-outline">Reopen Case</button>
                    @endif
                </div>
            </div>
        </div>

        <div class="physio-case-detail-grid">
            <div class="physio-case-detail-main space-y-6">
                {{-- Sessions --}}
                <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                        <h3 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">Sessions</h3>
                        <button type="button" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg px-4 py-2">+ New Session</button>
                    </div>
                    @if ($sessions->isEmpty())
                        <div class="px-6 py-10 text-center text-gray-400 text-sm">No sessions recorded yet.</div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50 border-b border-gray-100">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider w-10">#</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Duration</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Pain</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Notes</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50">
                                    @foreach ($sessions as $session)
                                        <tr class="hover:bg-gray-50 transition-colors">
                                            <td class="px-6 py-4 text-sm text-gray-400">{{ $loop->iteration }}</td>
                                            <td class="px-6 py-4 text-sm text-gray-700">{{ $session->session_date?->format('M d, Y') ?? '—' }}</td>
                                            <td class="px-6 py-4 text-sm text-gray-600">{{ $session->duration_minutes !== null ? $session->duration_minutes.' min' : '—' }}</td>
                                            <td class="px-6 py-4 text-sm text-gray-600">
                                                {{ $session->pain_level_before ?? '—' }} → {{ $session->pain_level_after ?? '—' }}
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-600 max-w-xs truncate" title="{{ $session->notes }}">
                                                {{ $session->notes ? Str::limit((string) $session->notes, 48) : '—' }}
                                            </td>
                                            <td class="px-6 py-4">
                                                <button type="button" class="text-sm font-medium text-blue-600 border border-blue-200 rounded-lg px-3 py-1.5 hover:bg-blue-50">View</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                {{-- Case info --}}
                <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6">
                    <div class="flex items-center justify-between border-b border-gray-100 pb-4 mb-4">
                        <h3 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">Case info</h3>
                        @if (! $this->editingCaseInfo)
                            <button type="button" wire:click="editCaseInfo" class="physio-pp-edit-btn text-sm text-blue-600 font-medium hover:text-blue-800">Edit</button>
                        @endif
                    </div>

                    @if ($this->editingCaseInfo)
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1" for="ec-title">Case title <span class="text-red-500">*</span></label>
                                <input id="ec-title" type="text" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm" wire:model.blur="editTitle">
                                @error('editTitle')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1" for="ec-status">Status</label>
                                <select id="ec-status" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm" wire:model.blur="editStatus">
                                    <option value="active">Active</option>
                                    <option value="on_hold">On Hold</option>
                                    <option value="closed">Closed</option>
                                </select>
                                @error('editStatus')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1" for="ec-dx">Diagnosis</label>
                                <textarea id="ec-dx" rows="3" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm" wire:model.blur="editDiagnose"></textarea>
                                @error('editDiagnose')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1" for="ec-type">Injury type</label>
                                <input id="ec-type" type="text" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm" wire:model.blur="editInjuryType">
                                @error('editInjuryType')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1" for="ec-cause">Cause</label>
                                <input id="ec-cause" type="text" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm" wire:model.blur="editCause">
                                @error('editCause')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1" for="ec-notes">Notes</label>
                                <textarea id="ec-notes" rows="3" class="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm" wire:model.blur="editNotes"></textarea>
                                @error('editNotes')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                            <div class="flex justify-end gap-3 pt-2">
                                <button type="button" wire:click="cancelCaseInfo" class="text-sm font-medium text-gray-600 hover:text-gray-800">Cancel</button>
                                <button type="button" wire:click="saveCaseInfo" wire:loading.attr="disabled" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg px-4 py-2">Save changes</button>
                            </div>
                        </div>
                    @else
                        <dl class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium text-gray-400 uppercase tracking-wide">Diagnosis</dt>
                                <dd class="mt-1 text-sm text-gray-900 whitespace-pre-wrap">{{ $case->diagnose ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-gray-400 uppercase tracking-wide">Injury type</dt>
                                <dd class="mt-1 text-sm text-gray-900">{{ $case->injury_type ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-gray-400 uppercase tracking-wide">Cause</dt>
                                <dd class="mt-1 text-sm text-gray-900">{{ $case->cause ?: '—' }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium text-gray-400 uppercase tracking-wide">Notes</dt>
                                <dd class="mt-1 text-sm text-gray-900 whitespace-pre-wrap">{{ $case->notes ?: '—' }}</dd>
                            </div>
                        </dl>
                    @endif
                </div>

                {{-- Documents --}}
                <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                        <h3 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">Documents</h3>
                        <button type="button" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg px-4 py-2">Upload Document</button>
                    </div>
                    @if ($documents->isEmpty())
                        <div class="px-6 py-10 text-center text-gray-400 text-sm">No documents uploaded yet.</div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50 border-b border-gray-100">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">File name</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Type</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Category</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Uploaded by</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Download</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50">
                                    @foreach ($documents as $document)
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 text-sm text-gray-900">{{ basename((string) $document->file_url) }}</td>
                                            <td class="px-6 py-4 text-sm text-gray-600">{{ $document->file_type ?: '—' }}</td>
                                            <td class="px-6 py-4 text-sm text-gray-600">{{ $document->category ?: '—' }}</td>
                                            <td class="px-6 py-4 text-sm text-gray-600">{{ $document->uploader?->fullName() ?? '—' }}</td>
                                            <td class="px-6 py-4 text-sm text-gray-500">{{ $document->created_at?->format('M d, Y') ?? '—' }}</td>
                                            <td class="px-6 py-4">
                                                @if ($document->file_url)
                                                    <a href="{{ $document->file_url }}" class="text-sm font-medium text-blue-600 hover:text-blue-800" download>Download</a>
                                                @else
                                                    <span class="text-gray-300">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <aside class="physio-case-detail-aside space-y-4">
                <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
                    <h3 class="text-sm font-semibold text-gray-400 uppercase tracking-wider mb-4">Assessments</h3>

                    <div class="space-y-3">
                        <div class="border border-gray-100 rounded-lg p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-medium text-gray-700">Physical Assessment</span>
                                @if ($physicalAssessment)
                                    <span class="text-xs text-green-600 font-medium">✓ Filled</span>
                                @else
                                    <span class="text-xs text-gray-400">Not filled</span>
                                @endif
                            </div>
                            @if ($physicalAssessment)
                                <p class="text-xs text-gray-500 mt-2">Pain: {{ $physicalAssessment->pain_level ?? '—' }} · Mobility: {{ $physicalAssessment->mobility_limitation ?: '—' }}</p>
                                <p class="text-xs text-gray-400 mt-1">{{ $physicalAssessment->updated_at?->format('M d, Y') ?? '' }}</p>
                            @endif
                            <button type="button" class="mt-3 text-sm text-blue-600 hover:text-blue-800">{{ $physicalAssessment ? 'Update' : 'Fill Assessment' }}</button>
                        </div>

                        <div class="border border-gray-100 rounded-lg p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-medium text-gray-700">Lifestyle Assessment</span>
                                @if ($lifestyle)
                                    <span class="text-xs text-green-600 font-medium">✓ Filled</span>
                                @else
                                    <span class="text-xs text-gray-400">Not filled</span>
                                @endif
                            </div>
                            @if ($lifestyle)
                                <p class="text-xs text-gray-500 mt-2">Sleep: {{ $lifestyle->sleep_quality ?: '—' }} · Work: {{ $lifestyle->work_type ?: '—' }}</p>
                                <p class="text-xs text-gray-400 mt-1">{{ $lifestyle->updated_at?->format('M d, Y') ?? '' }}</p>
                            @endif
                            <button type="button" class="mt-3 text-sm text-blue-600 hover:text-blue-800">{{ $lifestyle ? 'Update' : 'Fill Assessment' }}</button>
                        </div>

                        <div class="border border-gray-100 rounded-lg p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-medium text-gray-700">Psychological Assessment</span>
                                @if ($psychological)
                                    <span class="text-xs text-green-600 font-medium">✓ Filled</span>
                                @else
                                    <span class="text-xs text-gray-400">Not filled</span>
                                @endif
                            </div>
                            @if ($psychological)
                                <p class="text-xs text-gray-500 mt-2">Stress: {{ $psychological->stress_level ?? '—' }} · Motivation: {{ $psychological->motivation_level ?? '—' }}</p>
                                <p class="text-xs text-gray-400 mt-1">{{ $psychological->updated_at?->format('M d, Y') ?? '' }}</p>
                            @endif
                            <button type="button" class="mt-3 text-sm text-blue-600 hover:text-blue-800">{{ $psychological ? 'Update' : 'Fill Assessment' }}</button>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
@endif
