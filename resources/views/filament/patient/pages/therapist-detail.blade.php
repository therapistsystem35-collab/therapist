<x-filament::page>
    @push('styles')
        <link
            href="{{ asset('css/filament/Patient/Pages/therapist-detail.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/therapist-detail.css')) ? filemtime(public_path('css/filament/Patient/Pages/therapist-detail.css')) : 1 }}"
            rel="stylesheet"
        >
        <link
            href="{{ asset('css/filament/Patient/Pages/dark-overrides.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/dark-overrides.css')) ? filemtime(public_path('css/filament/Patient/Pages/dark-overrides.css')) : 1 }}"
            rel="stylesheet"
        >
    @endpush

    @php
        $relationship = $this->patient;
        $therapistUser = $relationship->therapist;
        $therapistName = trim(collect([$therapistUser?->first_name, $therapistUser?->last_name])->filter()->implode(' '));
        $therapistName = $therapistName !== '' ? \Illuminate\Support\Str::title($therapistName) : 'Your therapist';
        $therapistType = $relationship->therapist?->therapistProfile?->type?->value ?? 'Therapist';
        $isCaseActive = $relationship->injuries->where('status', 'active')->isNotEmpty();
        $injuries = $relationship->injuries;
        $phoneFormatted = filled($therapistUser?->phone)
            ? app(\App\Domains\Patients\Support\PhoneDisplayFormatter::class)->format($therapistUser->phone)
            : null;
        $headerSubtitle = collect([
            $therapistType,
            $phoneFormatted,
            $therapistUser?->email,
        ])->filter()->implode(' · ');
    @endphp

    <div class="td-page">

        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        <x-ui.admin-page-header
            :title="$therapistName"
            :subtitle="$headerSubtitle"
        >
            <x-slot:meta>
                <span @class([
                    'admin-page-header__badge',
                    'admin-page-header__badge--success' => $isCaseActive,
                    'admin-page-header__badge--muted' => ! $isCaseActive,
                ])>
                    {{ $isCaseActive ? 'Active' : 'Inactive' }}
                </span>
                <span class="admin-page-header__badge admin-page-header__badge--muted">Access approved</span>
            </x-slot:meta>
        </x-ui.admin-page-header>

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
                                        Since {{ $injury->injury_date?->format('M d, Y') ?? '—' }}
                                    @else
                                        Closed {{ $injury->end_date?->format('M d, Y') ?? '—' }}
                                    @endif
                                    <span class="td-case-meta-sep" aria-hidden="true">·</span>
                                    @if ($sessionCount === 0)
                                        No sessions
                                    @else
                                        {{ $sessionCount }} {{ \Illuminate\Support\Str::plural('session', $sessionCount) }}
                                    @endif
                                </p>
                            </div>
                            <a
                                href="{{ \App\Filament\Patient\Pages\CaseDetail::getUrl(['encryptedInjuryId' => \App\Core\Support\EncryptedId::encode($injury->id)], panel: 'patient') }}"
                                class="tm-btn tm-btn--ghost td-case-btn"
                            >
                                View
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
