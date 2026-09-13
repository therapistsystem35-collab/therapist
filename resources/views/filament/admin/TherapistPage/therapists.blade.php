@php
    $therapistsCssVer = @filemtime(public_path('css/filament/Admin/Pages/therapists.css')) ?: time();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/therapists.css') }}?v={{ $therapistsCssVer }}" rel="stylesheet">
    @endpush

    <div
        class="therapists-page"
        x-data="{
            createModalOpen: false,
            therapistCreateSubmitting: false,
            deleteModalOpen: false,
            deleteConfirming: false,
            pendingDeleteTherapistId: null,
            pendingDeleteTherapistName: '',
            copiedEmail: '',
            copyEmailTimer: null,
            lockPageScroll(lock) {
                document.documentElement.style.overflow = lock ? 'hidden' : '';
                document.body.style.overflow = lock ? 'hidden' : '';
            },
            async copyTherapistEmail(email) {
                const value = String(email || '').trim();
                if (!value) {
                    return;
                }

                try {
                    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                        await navigator.clipboard.writeText(value);
                    } else {
                        const input = document.createElement('textarea');
                        input.value = value;
                        input.setAttribute('readonly', '');
                        input.style.position = 'fixed';
                        input.style.top = '-1000px';
                        document.body.appendChild(input);
                        input.select();
                        document.execCommand('copy');
                        document.body.removeChild(input);
                    }

                    this.copiedEmail = value;
                    clearTimeout(this.copyEmailTimer);
                    this.copyEmailTimer = setTimeout(() => {
                        this.copiedEmail = '';
                    }, 1600);
                } catch (error) {
                    this.copiedEmail = '';
                }
            },
            /**
             * Production: nested AdminTherapistCreateModal. Tests: parent
             * Therapists (modal HTML via runningUnitTests bridge).
             */
            therapistCreateWire() {
                const el = document.querySelector('[data-admin-therapist-create-modal] [wire\\:id]');
                if (el && typeof Livewire !== 'undefined') {
                    const component = Livewire.find(el.getAttribute('wire:id'));
                    if (component) {
                        return component;
                    }
                }

                return $wire;
            },
            closeCreateTherapistModal() {
                if (this.therapistCreateSubmitting) {
                    return;
                }

                this.createModalOpen = false;
                this.therapistCreateWire().resetCreateForm();
            },
            closeCreateTherapistModalFromServer() {
                this.createModalOpen = false;
                this.therapistCreateSubmitting = false;
                this.therapistCreateWire().resetCreateForm();
            },
            openCreateTherapistModal() {
                this.createModalOpen = true;
                this.$dispatch('reset-therapist-create-client-errors');
                if (typeof Livewire !== 'undefined') {
                    Livewire.dispatch('open-admin-add-therapist');
                }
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
            filterApplySubmitting: false,
            filterClearSubmitting: false,
            submitApplyFilters() {
                return window.tlRunFilterApply(this, () => $wire.applyFilters(
                    document.getElementById('therapist-search')?.value ?? '',
                    document.getElementById('filter-status')?.value ?? '',
                    document.getElementById('filter-subscription')?.value ?? '',
                    document.getElementById('filter-ending')?.value ?? '',
                ));
            },
            submitClearFilters() {
                return window.tlRunFilterClear(this, () => $wire.clearFilters());
            },
        }"
        x-on:close-create-therapist-modal.window="closeCreateTherapistModalFromServer()"
        x-on:close-delete-therapist-modal.window="closeDeleteModal()"
        x-effect="lockPageScroll(createModalOpen || deleteModalOpen)"
    >
            <x-ui.admin-page-header
                title="Therapists"
                subtitle="Manage therapist accounts, subscriptions, and platform access."
            />

            <section class="therapists-page__stats" aria-label="Therapist statistics">
                <article class="therapists-page__stat">
                    <div class="therapists-page__stat-head">
                        <p class="therapists-page__stat-label">Total Therapists</p>
                        <span class="therapists-page__stat-icon" aria-hidden="true">
                            <x-heroicon-o-users class="size-5" />
                        </span>
                    </div>
                    <p class="therapists-page__stat-value">{{ number_format($stats['total']) }}</p>
                    <p class="therapists-page__stat-meta">All therapists on the platform</p>
                </article>

                <article class="therapists-page__stat">
                    <div class="therapists-page__stat-head">
                        <p class="therapists-page__stat-label">Active Therapists</p>
                        <span class="therapists-page__stat-icon therapists-page__stat-icon--success" aria-hidden="true">
                            <x-heroicon-o-check-circle class="size-5" />
                        </span>
                    </div>
                    <p class="therapists-page__stat-value therapists-page__stat-value--success">{{ number_format($stats['active']) }}</p>
                    <p class="therapists-page__stat-meta">Accounts currently active</p>
                </article>

                <article class="therapists-page__stat">
                    <div class="therapists-page__stat-head">
                        <p class="therapists-page__stat-label">Expiring Soon</p>
                        <span class="therapists-page__stat-icon therapists-page__stat-icon--warning" aria-hidden="true">
                            <x-heroicon-o-clock class="size-5" />
                        </span>
                    </div>
                    <p class="therapists-page__stat-value therapists-page__stat-value--warning">{{ number_format($stats['expiring_soon']) }}</p>
                    <p class="therapists-page__stat-meta">Subscriptions expiring within 30 days</p>
                </article>
            </section>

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
                                wire:model.live.debounce.300ms="draftSearch"
                                x-on:keydown.enter.prevent="submitApplyFilters()"
                            />
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-status">Status</label>
                            <select id="filter-status" class="therapists-page__select" wire:model.live="draftStatus">
                                <option value="all">All account statuses</option>
                                <option value="active">Active</option>
                                <option value="suspended">Suspended</option>
                            </select>
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-subscription">Subscription</label>
                            <select id="filter-subscription" class="therapists-page__select" wire:model.live="draftPlanId">
                                <option value="all">All plans</option>
                                @foreach ($this->selectableSubscriptionPlans as $plan)
                                    <option value="{{ $plan->id }}">{{ \App\Domains\Subscriptions\Enums\SubscriptionPlan::tryFrom($plan->name)?->label() ?? ucfirst((string) $plan->name) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-ending">Ending</label>
                            <select id="filter-ending" class="therapists-page__select" wire:model.live="draftEndingWithin">
                                <option value="all">Any time</option>
                                <option value="today">Ends today</option>
                                <option value="week">Ends this week</option>
                                <option value="month">Ends this month</option>
                            </select>
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter therapists-page__filterbar-clear">
                            <span class="therapists-page__label therapists-page__label--spacer" aria-hidden="true">&nbsp;</span>
                            <div class="therapists-page__filter-actions">
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                                    x-on:click="submitApplyFilters()"
                                    x-bind:disabled="filterApplySubmitting"
                                    wire:loading.attr="disabled"
                                    wire:target="applyFilters,clearFilters"
                                >
                                    <span class="pcd-btn__label">Apply</span>
                                </button>
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                    x-on:click="submitClearFilters()"
                                    x-bind:disabled="filterClearSubmitting"
                                    wire:loading.attr="disabled"
                                    wire:target="applyFilters,clearFilters"
                                >
                                    <span class="pcd-btn__label">Clear</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="therapists-page__filterbar-right" aria-label="Top action">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--primary-sm"
                            x-on:click="openCreateTherapistModal()"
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
                {{-- Do not put $search in wire:key — remounting the table on every
                     keystroke breaks loading overlays and makes filters feel stuck. --}}
                wire:key="therapists-table-{{ $status }}-{{ $planId }}-{{ $endingWithin }}-{{ $therapists->currentPage() }}"
            >
                <div class="therapists-page__table-container tl-loading-table-anchor">

                    <x-loading.table-overlay target="applyFilters,clearFilters,gotoPage,setTherapistActive" />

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
                                    <th class="therapists-page__actions-col min-w-[88px] w-[88px] whitespace-nowrap px-3 py-0">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($therapists as $profile)
                                    @php
                                        $user = $profile->user;
                                        $userName = $user?->fullName() ?? '';
                                        $userInitials = $user?->initials() ?? '';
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
                                        title="View {{ $userName }}"
                                        aria-label="View {{ $userName }}"
                                        x-on:click="
                                            if ($event.target.closest('a, button, input, label, summary, .therapists-page__row-actions, .therapists-page__email, .therapist-active-toggle-wrap, .pcd-icon-btn, .at-switch')) {
                                                return;
                                            }
                                            window.location.href = $el.dataset.href;
                                        "
                                        x-on:keydown.enter.prevent="window.location.href = $el.dataset.href"
                                        x-on:keydown.space.prevent="window.location.href = $el.dataset.href"
                                    >
                                        <td class="therapists-page__col-name">
                                            <div class="therapists-page__name">
                                                <span class="therapists-page__avatar" aria-hidden="true">
                                                    {{ $userInitials }}
                                                </span>
                                                <div class="therapists-page__name-meta">
                                                    <p class="therapists-page__name-title">
                                                        <a href="{{ $therapistDetailsUrl }}"
                                                           class="therapists-page__name-link">
                                                            {{ $userName }}
                                                        </a>
                                                    </p>
                                                    <p class="therapists-page__name-sub">{{ $profile->type->value }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td><span class="therapists-page__phone">@phoneDisplay($user->phone)</span></td>
                                        <td>
                                            <div class="therapists-page__email">
                                                <span class="therapists-page__email-text" title="{{ $user->email }}">{{ $user->email }}</span>
                                                <button
                                                    type="button"
                                                    class="pcd-icon-btn therapists-page__copy-btn"
                                                    data-email="{{ $user->email }}"
                                                    title="Copy email"
                                                    aria-label="Copy {{ $user->email }}"
                                                    x-bind:class="{ 'is-copied': copiedEmail === $el.dataset.email }"
                                                    x-on:click.stop="copyTherapistEmail($el.dataset.email)"
                                                    x-bind:title="copiedEmail === $el.dataset.email ? 'Copied' : 'Copy email'"
                                                    x-bind:aria-label="copiedEmail === $el.dataset.email ? ('Copied ' + $el.dataset.email) : ('Copy ' + $el.dataset.email)"
                                                >
                                                    <span x-show="copiedEmail !== $el.closest('[data-email]').dataset.email">
                                                        <x-heroicon-o-clipboard class="pcd-icon" aria-hidden="true" />
                                                    </span>
                                                    <span x-show="copiedEmail === $el.closest('[data-email]').dataset.email" x-cloak>
                                                        <x-heroicon-o-check class="pcd-icon" aria-hidden="true" />
                                                    </span>
                                                </button>
                                            </div>
                                        </td>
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
                                        <td class="therapists-page__actions-col min-w-[88px] w-[88px] whitespace-nowrap px-3 py-0">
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
                                                    x-on:click="openDeleteModal({{ $profile->id }}, @js($userName))"
                                                    aria-label="Delete"
                                                >
                                                    <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6">
                                            <x-ui.empty-state
                                                title="No therapists found"
                                                description="Try adjusting your filters or add a new therapist."
                                                icon="users"
                                                size="compact"
                                            />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            @php
                $paginator = $therapists;
            @endphp

            <section
                class="therapists-page__pagination"
                aria-label="Pagination"
                wire:key="therapists-pagination-{{ $status }}-{{ $planId }}-{{ $endingWithin }}-{{ $paginator->currentPage() }}"
            >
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

        {{--
            Therapist create modal (Phase 20).

            Production mounts nested Livewire AdminTherapistCreateModal.
            Pest uses the parent include bridge so Livewire::test(Therapists)
            still owns form methods via ManagesAdminTherapistCreate.
        --}}
        @if(app()->runningUnitTests())
            @include('filament.admin.TherapistPage.AddTherapist')
        @else
            <div data-admin-therapist-create-modal>
                @livewire(\App\Filament\Admin\Livewire\AdminTherapistCreateModal::class, key('admin-therapist-create-modal'))
            </div>
        @endif

        @include('filament.admin.TherapistPage.DeleteTherapistConfirm')
    </div>
</x-filament::page>
