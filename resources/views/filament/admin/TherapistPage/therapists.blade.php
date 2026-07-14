@php
    $therapistsCssVer = @filemtime(public_path('css/filament/Admin/Pages/therapists.css')) ?: time();
    $adminDashCssVer = @filemtime(public_path('css/filament/Admin/Pages/admin-dashboard.css')) ?: time();
    $formModalCssVer = @filemtime(public_path('css/filament/form-modal.css')) ?: time();
    $paginationCssVer = @filemtime(public_path('css/filament/shared/pagination-footer.css')) ?: time();
    $patientCaseCssVer = @filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) ?: time();
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}?v={{ $adminDashCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ $patientCaseCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/therapists.css') }}?v={{ $therapistsCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}?v={{ $formModalCssVer }}" rel="stylesheet">
    <link href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ $paginationCssVer }}" rel="stylesheet">

    <div
        class="therapists-page"
        x-data="{
            createModalOpen: false,
            therapistCreateSubmitting: false,
            deleteModalOpen: false,
            deleteConfirming: false,
            pendingDeleteTherapistId: null,
            pendingDeleteTherapistName: '',
            closeCreateTherapistModal() {
                if (this.therapistCreateSubmitting) {
                    return;
                }

                this.createModalOpen = false;
                $wire.resetCreateForm();
            },
            closeCreateTherapistModalFromServer() {
                this.createModalOpen = false;
                this.therapistCreateSubmitting = false;
                $wire.resetCreateForm();
            },
            openDeleteModal(id, name) {
                this.pendingDeleteTherapistId = id;
                this.pendingDeleteTherapistName = name;
                this.deleteModalOpen = true;
            },
            closeDeleteModal() {
                this.deleteModalOpen = false;
                this.deleteConfirming = false;
                this.pendingDeleteTherapistId = null;
                this.pendingDeleteTherapistName = '';
            },
            async confirmDeleteTherapist() {
                if (this.deleteConfirming || this.pendingDeleteTherapistId === null) {
                    return;
                }
                this.deleteConfirming = true;
                try {
                    await $wire.confirmDeleteTherapist(this.pendingDeleteTherapistId);
                } finally {
                    this.deleteConfirming = false;
                }
            },
        }"
        x-on:close-create-therapist-modal.window="closeCreateTherapistModalFromServer()"
        x-on:close-delete-therapist-modal.window="closeDeleteModal()"
        x-effect="document.body.style.overflow = (createModalOpen || deleteModalOpen) ? 'hidden' : ''"
    >
            <x-ui.admin-page-header
                title="Therapists"
                subtitle="Manage therapist accounts, subscriptions, and platform access."
            />

            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:24px;">
                <div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;padding:20px 24px;">
                    <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:12px;">
                        <span style="font-size:12px;font-weight:600;color:#9CA3AF;letter-spacing:0.05em;text-transform:uppercase;">
                            Total Therapists
                        </span>
                        <x-heroicon-o-users style="width:20px;height:20px;color:#9CA3AF;" />
                    </div>
                    <div style="font-size:28px;font-weight:700;color:#111827;margin-bottom:4px;">
                        {{ number_format($stats['total']) }}
                    </div>
                    <div style="font-size:13px;color:#9CA3AF;">All therapists on the platform</div>
                </div>

                <div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;padding:20px 24px;">
                    <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:12px;">
                        <span style="font-size:12px;font-weight:600;color:#9CA3AF;letter-spacing:0.05em;text-transform:uppercase;">
                            Active Therapists
                        </span>
                        <x-heroicon-o-check-circle style="width:20px;height:20px;color:#16a34a;" />
                    </div>
                    <div style="font-size:28px;font-weight:700;color:#16a34a;margin-bottom:4px;">
                        {{ number_format($stats['active']) }}
                    </div>
                    <div style="font-size:13px;color:#9CA3AF;">Accounts currently active</div>
                </div>

                <div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;padding:20px 24px;">
                    <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:12px;">
                        <span style="font-size:12px;font-weight:600;color:#9CA3AF;letter-spacing:0.05em;text-transform:uppercase;">
                            Expiring Soon
                        </span>
                        <x-heroicon-o-clock style="width:20px;height:20px;color:#d97706;" />
                    </div>
                    <div style="font-size:28px;font-weight:700;color:#d97706;margin-bottom:4px;">
                        {{ number_format($stats['expiring_soon']) }}
                    </div>
                    <div style="font-size:13px;color:#9CA3AF;">Subscriptions expiring within 30 days</div>
                </div>
            </div>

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

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-ending">Ending</label>
                            <select id="filter-ending" class="therapists-page__select" wire:model.live="endingWithin">
                                <option value="">Any time</option>
                                <option value="today">Ends today</option>
                                <option value="week">Ends this week</option>
                                <option value="month">Ends this month</option>
                            </select>
                        </div>
                    </div>

                    <div class="therapists-page__filterbar-right" aria-label="Top action">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--primary-sm"
                            x-on:click="createModalOpen = true; $dispatch('reset-therapist-create-client-errors')"
                        >
                            <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Add therapist</span>
                        </button>
                    </div>
                </div>
            </section>

            <section
                id="therapists-table-section"
                class="therapists-page__table-section"
                aria-label="Therapists table"
            >
                <div class="therapists-page__table-container tl-loading-table-anchor">

                    <x-loading.table-overlay target="gotoPage,search,status,planId,endingWithin,setTherapistActive" />

                    {{-- Only this wrapper scrolls horizontally — table is direct child --}}
                    <div class="therapists-page__table-scroller">
                        <table class="therapists-page__table">
                            <thead>
                                <tr>
                                    <th class="therapists-page__col-name">Therapist Name</th>
                                    <th>Phone Number</th>
                                    <th>Email</th>
                                    <th>Subscription</th>
                                    <th class="therapists-page__col-active">Active</th>
                                    <th class="therapists-page__actions-col" style="min-width:88px;width:88px;white-space:nowrap;padding:0 12px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->therapists as $profile)
                                    @php
                                        $user = $profile->user;
                                        $therapistDetailsUrl = \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl([
                                            'therapist_id' => encrypt($profile->id),
                                        ]);
                                    @endphp
                                    @if ($user === null)
                                        @continue
                                    @endif
                                    <tr
                                        class="therapists-page__row therapists-page__row--clickable"
                                        role="link"
                                        tabindex="0"
                                        data-href="{{ $therapistDetailsUrl }}"
                                        aria-label="View {{ $user->fullName() }}"
                                        onclick="if (event.target.closest('a, button, input, label, summary, .therapists-page__row-actions, .therapist-active-toggle-wrap')) return; window.location.href = this.dataset.href;"
                                        onkeydown="if (event.key !== 'Enter' && event.key !== ' ') return; if (event.target !== this) return; event.preventDefault(); window.location.href = this.dataset.href;"
                                    >
                                        <td class="therapists-page__col-name">
                                            <div class="therapists-page__name">
                                                <span class="therapists-page__avatar" aria-hidden="true">
                                                    {{ strtoupper($user->initials()) }}
                                                </span>
                                                <div class="therapists-page__name-meta">
                                                    <p class="therapists-page__name-title">
                                                        <a href="{{ $therapistDetailsUrl }}"
                                                           class="therapists-page__name-link">
                                                            {{ $user->fullName() }}
                                                        </a>
                                                    </p>
                                                    <p class="therapists-page__name-sub">{{ $profile->type->value }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td><span class="therapists-page__phone">{{ $profile->phone }}</span></td>
                                        <td>{{ $user->email }}</td>
                                        <td>
                                            @php $sub = $user->subscriptions->first(); @endphp
                                            @if ($sub)
                                                @php
                                                    $subscriptionActive = $profile->subscription_ends_at === null
                                                        || $profile->subscription_ends_at->isFuture();
                                                @endphp
                                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $subscriptionActive ? 'success' : 'danger' }}">
                                                    {{ $sub->plan?->name ? ucfirst($sub->plan->name) : ($subscriptionActive ? 'Active' : 'Expired') }}
                                                </span>
                                            @else
                                                <span class="admin-dashboard__badge admin-dashboard__badge--neutral">None</span>
                                            @endif
                                        </td>
                                        <td class="therapists-page__col-active">
                                            @include('filament.admin.TherapistPage.partials.therapist-active-toggle-control', [
                                                'therapistId' => $profile->id,
                                                'isActive' => (bool) $user->is_active,
                                            ])
                                        </td>
                                        <td class="therapists-page__actions-col" style="min-width:88px;width:88px;white-space:nowrap;padding:0 12px;">
                                            <div class="therapists-page__row-actions" role="group">
                                                <a
                                                    class="pcd-icon-btn pcd-icon-btn--edit"
                                                    href="{{ $therapistDetailsUrl }}"
                                                    aria-label="View"
                                                >
                                                    <x-physio.icon name="eye" class="pcd-icon" aria-hidden="true" />
                                                </a>
                                                <button
                                                    type="button"
                                                    class="pcd-icon-btn pcd-icon-btn--danger"
                                                    x-on:click="openDeleteModal({{ $profile->id }}, @js($user->fullName()))"
                                                    aria-label="Delete"
                                                >
                                                    <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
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
                $paginator = $this->therapists;
            @endphp

            <section class="therapists-page__pagination" aria-label="Pagination">
                <x-ui.pagination-footer
                    :total="$paginator->total()"
                    :per-page="$paginator->perPage()"
                    :current-page="$paginator->currentPage()"
                    :has-more="$paginator->hasMorePages()"
                    :has-prev="$paginator->currentPage() > 1"
                    :next-cursor="(string) ($paginator->currentPage() + 1)"
                    :prev-cursor="(string) ($paginator->currentPage() - 1)"
                    on-next="gotoPage"
                    on-prev="gotoPage"
                    label="therapists"
                />
            </section>

        @include('filament.admin.TherapistPage.AddTherapist')

        @include('filament.admin.TherapistPage.DeleteTherapistConfirm')
    </div>

    <script nonce="{{ $cspNonce }}">
        // Scroll to top of table after Livewire page change
        window.addEventListener('page-changed', () => {
            const section = document.getElementById('therapists-table-section');
            if (section) {
                section.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    </script>
</x-filament::page>
