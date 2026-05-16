<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/therapists.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    <div
        class="admin-page-shell"
        x-data="{ createModalOpen: false }"
        x-on:close-create-therapist-modal.window="createModalOpen = false; $wire.resetCreateForm()"
        x-effect="document.body.style.overflow = createModalOpen ? 'hidden' : ''"
    >
        <div class="admin-page-shell__card therapists-page">
            <section class="therapists-page__toolbar" aria-label="Therapist filters">
                <div class="therapists-page__filterbar">
                    <div class="therapists-page__filterbar-left" role="group" aria-label="Filter controls">
                        <div class="therapists-page__filter therapists-page__filterbar-search">
                            <label class="therapists-page__label" for="therapist-search">Search</label>
                            <input
                                id="therapist-search"
                                name="search"
                                type="search"
                                class="therapists-page__input"
                                placeholder="Search by name or email..."
                                wire:model.live.debounce.300ms="search"
                            />
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-status">Status</label>
                            <select id="filter-status" class="therapists-page__select" wire:model.live="status">
                                <option value="">All account statuses</option>
                                <option value="active">Active</option>
                                <option value="suspended">Suspended</option>
                            </select>
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-subscription">Subscription</label>
                            <select id="filter-subscription" class="therapists-page__select" wire:model.live="planId">
                                <option value="">All plans</option>
                                @foreach ($this->selectableSubscriptionPlans as $plan)
                                    <option value="{{ $plan->id }}">{{ \App\Domains\Subscriptions\Enums\SubscriptionPlan::tryFrom($plan->name)?->label() ?? ucfirst((string) $plan->name) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="therapists-page__filterbar-right" aria-label="Top action">
                        <button
                            class="therapists-page__primary-btn"
                            type="button"
                            x-on:click="createModalOpen = true; $dispatch('reset-therapist-create-client-errors')"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 5v14"></path>
                                <path d="M5 12h14"></path>
                            </svg>
                            Add therapist
                        </button>
                    </div>
                </div>
            </section>

            <section
                id="therapists-table-section"
                class="therapists-page__table-section"
                aria-label="Therapists table"
            >
                <div class="therapists-page__table-container">

                    {{-- Loading overlay --}}
                    <div
                        wire:loading
                        wire:target="gotoPage,search,status,planId"
                        class="therapists-page__table-loading"
                    >
                        <div class="therapists-page__table-loading-bar"></div>
                    </div>

                    {{-- Dim the table while loading --}}
                    <div
                        wire:loading
                        wire:target="gotoPage,search,status,planId"
                        class="therapists-page__table-loading-dim"
                    ></div>

                    {{-- Only this wrapper scrolls horizontally — table is direct child --}}
                    <div class="therapists-page__table-scroller">
                        <table class="therapists-page__table">
                            <thead>
                                <tr>
                                    <th class="therapists-page__col-name">Therapist Name</th>
                                    <th>Phone Number</th>
                                    <th>Email</th>
                                    <th>Subscription</th>
                                    <th>Account</th>
                                    <th class="therapists-page__actions-col" style="min-width:120px;width:120px;white-space:nowrap;padding:0 12px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->therapists as $profile)
                                    <tr>
                                        <td class="therapists-page__col-name">
                                            <div class="therapists-page__name">
                                                <span class="therapists-page__avatar" aria-hidden="true">
                                                    {{ strtoupper($profile->user->initials()) }}
                                                </span>
                                                <div class="therapists-page__name-meta">
                                                    <p class="therapists-page__name-title">
                                                        <a href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => encrypt($profile->id)]) }}"
                                                           class="therapists-page__name-link">
                                                            {{ $profile->user->fullName() }}
                                                        </a>
                                                    </p>
                                                    <p class="therapists-page__name-sub">{{ $profile->type->value }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td><span class="therapists-page__phone">{{ $profile->phone }}</span></td>
                                        <td>{{ $profile->user->email }}</td>
                                        <td>
                                            @if ($profile->user->subscriptions->first())
                                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $profile->user->subscriptions->first()->status->value === 'active' ? 'success' : ($profile->user->subscriptions->first()->status->value === 'trial' ? 'neutral' : 'danger') }}">
                                                    {{ ucfirst($profile->user->subscriptions->first()->status->value) }}
                                                </span>
                                            @else
                                                <span class="admin-dashboard__badge admin-dashboard__badge--neutral">None</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $profile->user->is_active ? 'success' : 'danger' }}">
                                                {{ $profile->user->is_active ? 'Active' : 'Suspended' }}
                                            </span>
                                        </td>
                                        <td class="therapists-page__actions-col" style="min-width:120px;width:120px;white-space:nowrap;padding:0 12px;">
                                            <div class="therapists-page__row-actions" role="group">
                                                <a class="therapists-page__action-btn"
                                                   href="{{ \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(['therapist_id' => encrypt($profile->id)]) }}"
                                                   aria-label="View">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"/>
                                                        <circle cx="12" cy="12" r="3"/>
                                                    </svg>
                                                </a>
                                                @if ($profile->user->is_active)
                                                    <button
                                                        type="button"
                                                        class="therapists-page__action-btn therapists-page__action-btn--danger"
                                                        wire:click="toggleStatus({{ $profile->id }})"
                                                        wire:confirm="Are you sure you want to suspend this therapist?"
                                                        aria-label="Suspend">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                            <path d="M18.5 14.5V6.5a2 2 0 0 0-2-2h-9a2 2 0 0 0-2 2v8"/>
                                                            <path d="M6 14h12l-2 8H8l-2-8Z"/>
                                                        </svg>
                                                    </button>
                                                @else
                                                    <button
                                                        type="button"
                                                        class="therapists-page__action-btn"
                                                        wire:click="toggleStatus({{ $profile->id }})"
                                                        wire:confirm="Are you sure you want to activate this therapist?"
                                                        aria-label="Activate">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                            <path d="M18.5 14.5V6.5a2 2 0 0 0-2-2h-9a2 2 0 0 0-2 2v8"/>
                                                            <path d="M6 14h12l-2 8H8l-2-8Z"/>
                                                        </svg>
                                                    </button>
                                                @endif
                                                <button
                                                    class="therapists-page__action-btn therapists-page__action-btn--danger"
                                                    wire:click="deleteTherapist({{ $profile->id }})"
                                                    wire:confirm="Are you sure you want to delete this therapist?"
                                                    aria-label="Delete">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                        <path d="M3 6h18"/><path d="M8 6V4h8v2"/>
                                                        <path d="M6 6l1 16h10l1-16"/>
                                                    </svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="therapists-page__empty">
                                            No therapists found.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            @php
                $paginator    = $this->therapists;
                $total        = $paginator->total();
                $currentPage  = $paginator->currentPage();
                $lastPage     = $paginator->lastPage();
                $from         = $paginator->firstItem() ?? 0;
                $to           = $paginator->lastItem() ?? 0;

                // Build page range: show max 5 page buttons around current page
                $start = max(1, $currentPage - 2);
                $end   = min($lastPage, $currentPage + 2);
            @endphp

            @if ($total > 0)
            <section class="therapists-page__pagination" aria-label="Pagination">
                <div class="therapists-page__pagination-wrap">

                    {{-- Showing info --}}
                    <p class="therapists-page__pagination-info">
                        Showing <strong>{{ $from }}–{{ $to }}</strong>
                        of <strong>{{ $total }}</strong> therapists
                    </p>

                    {{-- Page controls --}}
                    @if ($lastPage > 1)
                    <div class="therapists-page__pagination-controls" role="navigation" aria-label="Page navigation">

                        {{-- Previous --}}
                        <button
                            class="therapists-page__page-btn therapists-page__page-btn--arrow"
                            type="button"
                            aria-label="Previous page"
                            wire:click="gotoPage({{ $currentPage - 1 }})"
                            @if($currentPage <= 1) disabled @endif
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="m15 18-6-6 6-6"/>
                            </svg>
                        </button>

                        {{-- First page if not in range --}}
                        @if ($start > 1)
                            <button
                                class="therapists-page__page-btn"
                                type="button"
                                wire:click="gotoPage(1)"
                            >1</button>
                            @if ($start > 2)
                                <span class="therapists-page__page-dots">…</span>
                            @endif
                        @endif

                        {{-- Page number buttons --}}
                        @for ($i = $start; $i <= $end; $i++)
                            <button
                                class="therapists-page__page-btn {{ $i === $currentPage ? 'therapists-page__page-btn--active' : '' }}"
                                type="button"
                                wire:click="gotoPage({{ $i }})"
                                @if($i === $currentPage) aria-current="page" @endif
                            >{{ $i }}</button>
                        @endfor

                        {{-- Last page if not in range --}}
                        @if ($end < $lastPage)
                            @if ($end < $lastPage - 1)
                                <span class="therapists-page__page-dots">…</span>
                            @endif
                            <button
                                class="therapists-page__page-btn"
                                type="button"
                                wire:click="gotoPage({{ $lastPage }})"
                            >{{ $lastPage }}</button>
                        @endif

                        {{-- Next --}}
                        <button
                            class="therapists-page__page-btn therapists-page__page-btn--arrow"
                            type="button"
                            aria-label="Next page"
                            wire:click="gotoPage({{ $currentPage + 1 }})"
                            @if($currentPage >= $lastPage) disabled @endif
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="m9 18 6-6-6-6"/>
                            </svg>
                        </button>

                    </div>
                    @endif

                </div>
            </section>
            @endif

        </div>

        @include('filament.admin.TherapistPage.AddTherapist')
    </div>

    <script src="{{ asset('js/filament/form-modal-validation.js') }}"></script>
    <script src="{{ asset('js/filament/Therapist/therapist-create-form.js') }}"></script>

    <script>
        // Scroll to top of table after Livewire page change
        window.addEventListener('page-changed', () => {
            const section = document.getElementById('therapists-table-section');
            if (section) {
                section.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    </script>
</x-filament::page>
