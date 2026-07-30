<x-filament::page>
    @push('styles')
        <link
            href="{{ asset('css/filament/Patient/Pages/therapist-detail.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/therapist-detail.css')) ? filemtime(public_path('css/filament/Patient/Pages/therapist-detail.css')) : 1 }}"
            rel="stylesheet"
        >
    @endpush

    @php
        $relationship = $this->patient;
        $therapistUser = $relationship->therapist;
        $therapistName = trim(collect([$therapistUser?->first_name, $therapistUser?->last_name])->filter()->implode(' '));
        $therapistName = $therapistName !== '' ? \Illuminate\Support\Str::title($therapistName) : 'Your therapist';
        $therapistType = $relationship->therapist?->therapistProfile?->type?->value;
        $initials = strtoupper(substr($therapistUser?->first_name ?? '?', 0, 1)) . strtoupper(substr($therapistUser?->last_name ?? '', 0, 1));
        $isCaseActive = $relationship->injuries->where('status', 'active')->isNotEmpty();
        $injuries = $relationship->injuries;
    @endphp

    <div class="td-page">

        <div class="td-back-row">
            <a href="{{ \App\Filament\Patient\Pages\Reports::getUrl(panel: 'patient') }}" class="td-back-link">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/>
                </svg>
                Home
            </a>
        </div>

        <article class="td-therapist-card">
            <div class="td-therapist-header">
                <span @class([
                    'td-watermark',
                    'td-watermark--active' => $isCaseActive,
                    'td-watermark--inactive' => ! $isCaseActive,
                ])>
                    {{ $isCaseActive ? 'Active' : 'Inactive' }}
                </span>
                <div class="td-avatar" aria-hidden="true">{{ $initials !== '' ? $initials : '?' }}</div>
            </div>

            <div class="td-therapist-body">
                <h1 class="td-therapist-name">{{ $therapistName }}</h1>
                <p class="td-therapist-role">{{ $therapistType ?? 'Therapist' }}</p>

                <ul class="td-contact">
                    @if ($therapistUser?->phone)
                        <li>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.023c-.37-.089-.77.036-1.004.29l-1.492 1.838a11.042 11.042 0 0 1-5.516-5.516l1.838-1.492a1.125 1.125 0 0 0 .29-1.004L8.091 4.852C7.966 4.351 7.516 4 7 4H5.75A2.25 2.25 0 0 0 3.5 6.25v.75Z"/>
                            </svg>
                            <span>@phoneDisplay($therapistUser->phone)</span>
                        </li>
                    @endif
                    @if ($therapistUser?->email)
                        <li>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/>
                            </svg>
                            <span>{{ $therapistUser->email }}</span>
                        </li>
                    @endif
                </ul>

                <div class="td-tags">
                    <span class="td-tag td-tag--sky">Access approved</span>
                </div>
            </div>
        </article>

        <section class="td-cases-section">
            <p class="td-section-label">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z"/>
                </svg>
                Cases
            </p>

            @if ($injuries->isNotEmpty())
                <div class="td-cases-list">
                    @foreach ($injuries as $injury)
                        @php
                            $isActive = $injury->status === 'active';
                            $sessionCount = $injury->workoutSessions->count();
                        @endphp

                        <article class="td-case-card" wire:key="case-{{ $injury->id }}">
                            <div class="td-case-card-main">
                                <div class="td-case-title-row">
                                    <h3 class="td-case-title">{{ $injury->title ?: 'Untitled case' }}</h3>
                                    <span @class([
                                        'td-status-badge',
                                        'td-status-badge--active' => $isActive,
                                        'td-status-badge--closed' => ! $isActive,
                                    ])>
                                        {{ $isActive ? 'Active' : 'Closed' }}
                                    </span>
                                </div>
                                <p class="td-case-meta">
                                    @if ($isActive)
                                        Active since {{ $injury->injury_date?->format('M d, Y') ?? '—' }}
                                    @else
                                        Closed {{ $injury->end_date?->format('M d, Y') ?? '—' }}
                                    @endif
                                </p>
                                <p class="td-case-sessions">
                                    @if ($sessionCount === 0)
                                        No sessions yet
                                    @else
                                        {{ $sessionCount }} {{ \Illuminate\Support\Str::plural('session', $sessionCount) }}
                                    @endif
                                </p>
                            </div>
                            <a
                                href="{{ \App\Filament\Patient\Pages\CaseDetail::getUrl(['encryptedInjuryId' => \App\Core\Support\EncryptedId::encode($injury->id)], panel: 'patient') }}"
                                class="tm-btn tm-btn--primary"
                            >
                                View case
                            </a>
                        </article>
                    @endforeach
                </div>
            @else
                <p class="td-cases-empty">No cases on record yet.</p>
            @endif
        </section>

    </div>
</x-filament::page>
