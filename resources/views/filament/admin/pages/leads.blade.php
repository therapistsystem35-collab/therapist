@php
    use App\Domains\TherapistLeads\Support\TherapistLeadStatusBadgeVariant;

    $leadsCssVer = @filemtime(public_path('css/filament/Admin/Pages/leads.css')) ?: time();
    $paginator = $this->leads;
    $leadRowsById = $paginator
        ->getCollection()
        ->mapWithKeys(static function (\App\Domains\TherapistLeads\Models\TherapistLead $lead): array {
            return [
                (string) $lead->id => [
                    'id' => (int) $lead->id,
                    'name' => (string) $lead->name,
                    'phone' => (string) $lead->phone,
                    'status' => $lead->status->value,
                    'source' => $lead->source?->value ?? '',
                    'follow_up_date' => $lead->follow_up_date?->format('Y-m-d') ?? '',
                    'notes' => (string) ($lead->notes ?? ''),
                ],
            ];
        })
        ->all();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/leads.css') }}?v={{ $leadsCssVer }}" rel="stylesheet">
    @endpush

    <script
        type="application/json"
        id="therapist-leads-rows-payload"
        wire:key="therapist-leads-rows-{{ $paginator->pluck('id')->join('-') }}-{{ $paginator->currentPage() }}"
    >@json($leadRowsById)</script>

    <div
        class="leads-page"
        x-data="{
            createModalOpen: false,
            editModalOpen: false,
            deleteModalOpen: false,
            leadCreateSubmitting: false,
            leadEditSubmitting: false,
            leadDeleteSubmitting: false,
            editingLeadIdLocal: null,
            pendingDeleteLeadId: null,
            pendingDeleteLeadName: '',
            editDraft: {
                name: '',
                phone: '',
                status: 'not_contacted',
                source: '',
                follow_up_date: '',
                notes: '',
            },
            rowsById: {},
            syncRowsById() {
                var el = document.getElementById('therapist-leads-rows-payload');
                if (!el || !el.textContent) {
                    return;
                }
                try {
                    this.rowsById = JSON.parse(el.textContent);
                } catch (error) {
                    // keep existing map
                }
            },
            closeCreateLeadModal() {
                if (this.leadCreateSubmitting) {
                    return;
                }
                this.createModalOpen = false;
                $wire.resetCreateForm();
            },
            closeCreateLeadModalFromServer() {
                this.createModalOpen = false;
                this.leadCreateSubmitting = false;
            },
            resetEditDraft() {
                this.editingLeadIdLocal = null;
                this.editDraft = {
                    name: '',
                    phone: '',
                    status: 'not_contacted',
                    source: '',
                    follow_up_date: '',
                    notes: '',
                };
            },
            openEditById(id) {
                var row = this.rowsById[String(id)] || this.rowsById[id];
                if (!row) {
                    return;
                }
                this.editingLeadIdLocal = Number(row.id);
                this.editDraft = {
                    name: String(row.name ?? ''),
                    phone: String(row.phone ?? ''),
                    status: String(row.status ?? 'not_contacted'),
                    source: String(row.source ?? ''),
                    follow_up_date: String(row.follow_up_date ?? ''),
                    notes: String(row.notes ?? ''),
                };
                this.editModalOpen = true;
            },
            closeEditLeadModal() {
                if (this.leadEditSubmitting) {
                    return;
                }
                this.editModalOpen = false;
                this.resetEditDraft();
                $wire.resetEditForm();
            },
            closeEditLeadModalFromServer() {
                this.editModalOpen = false;
                this.resetEditDraft();
            },
            openDeleteModal(id, name) {
                this.pendingDeleteLeadId = Number(id);
                this.pendingDeleteLeadName = String(name ?? '');
                this.deleteModalOpen = true;
            },
            closeDeleteLeadModal() {
                if (this.leadDeleteSubmitting) {
                    return;
                }
                this.deleteModalOpen = false;
                this.pendingDeleteLeadId = null;
                this.pendingDeleteLeadName = '';
            },
            closeDeleteLeadModalFromServer() {
                this.deleteModalOpen = false;
                this.pendingDeleteLeadId = null;
                this.pendingDeleteLeadName = '';
                this.leadDeleteSubmitting = false;
            },
            submitCreateLead(formEl) {
                if (this.leadCreateSubmitting || !formEl?.reportValidity()) {
                    return;
                }
                this.leadCreateSubmitting = true;
                $wire.createLead().finally(() => { this.leadCreateSubmitting = false; });
            },
            submitEditLead(formEl) {
                if (this.leadEditSubmitting || !formEl?.reportValidity() || !this.editingLeadIdLocal) {
                    return;
                }
                this.leadEditSubmitting = true;
                $wire.submitEditLeadFromClient(Number(this.editingLeadIdLocal), this.editDraft)
                    .finally(() => { this.leadEditSubmitting = false; });
            },
            confirmDeleteLead() {
                if (this.leadDeleteSubmitting || !this.pendingDeleteLeadId) {
                    return;
                }
                this.leadDeleteSubmitting = true;
                $wire.confirmDeleteLead(Number(this.pendingDeleteLeadId))
                    .finally(() => { this.leadDeleteSubmitting = false; });
            },
        }"
        x-init="
            syncRowsById();
            const onLeadRowsUpdated = () => syncRowsById();
            document.addEventListener('livewire:morph.updated', onLeadRowsUpdated);
            document.addEventListener('livewire:navigated', onLeadRowsUpdated);
        "
        x-on:close-create-lead-modal.window="closeCreateLeadModalFromServer()"
        x-on:close-edit-lead-modal.window="closeEditLeadModalFromServer()"
        x-on:close-delete-lead-modal.window="closeDeleteLeadModalFromServer()"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen || deleteModalOpen) ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="Leads"
            subtitle="Track therapists to follow up about subscribing."
        >
            <x-slot:actions>
                <button
                    type="button"
                    class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                    x-on:click="createModalOpen = true"
                >
                    <x-heroicon-o-plus class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                    <span class="pcd-btn__label">Add lead</span>
                </button>
            </x-slot:actions>
        </x-ui.admin-page-header>

        <section class="leads-page__panel" aria-label="Therapist leads">
            <div class="leads-page__toolbar" role="search" aria-label="Lead filters">
                <div class="leads-page__filterbar">
                    <div class="leads-page__filterbar-left" role="group" aria-label="Filter controls">
                        <div class="leads-page__filter leads-page__filterbar-search">
                            <label class="leads-page__label" for="leads-search">Search</label>
                            <input
                                id="leads-search"
                                type="search"
                                class="leads-page__input"
                                placeholder="Name or phone…"
                                wire:model.live.debounce.300ms="draftSearch"
                                x-on:keydown.enter.prevent="$wire.applyFilters()"
                            >
                        </div>

                        <div class="leads-page__filter leads-page__filterbar-filter">
                            <label class="leads-page__label" for="leads-status">Status</label>
                            <select id="leads-status" class="leads-page__select" wire:model.live="draftStatus">
                                <option value="all">All statuses</option>
                                @foreach ($this->statusOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="leads-page__filter leads-page__filterbar-filter">
                            <label class="leads-page__label" for="leads-source">Source</label>
                            <select id="leads-source" class="leads-page__select" wire:model.live="draftSource">
                                <option value="all">All sources</option>
                                @foreach ($this->sourceOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="leads-page__filter leads-page__filterbar-checkbox">
                            <span class="leads-page__label" id="leads-overdue-label">Follow-up</span>
                            <label class="leads-page__checkbox-control" for="leads-overdue" aria-labelledby="leads-overdue-label">
                                <input
                                    id="leads-overdue"
                                    type="checkbox"
                                    wire:model.live="draftOverdueOnly"
                                >
                                <span>Overdue only</span>
                            </label>
                        </div>

                        <div class="leads-page__filter leads-page__filterbar-actions">
                            <span class="leads-page__label leads-page__label--spacer" aria-hidden="true">&nbsp;</span>
                            <div class="leads-page__filter-actions">
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                                    wire:click="applyFilters"
                                    wire:loading.attr="disabled"
                                    wire:target="applyFilters,clearFilters"
                                >
                                    <span class="pcd-btn__label">Apply</span>
                                </button>
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                    wire:click="clearFilters"
                                    wire:loading.attr="disabled"
                                    wire:target="applyFilters,clearFilters"
                                >
                                    <span class="pcd-btn__label">Clear</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <p class="leads-page__summary" aria-live="polite">
                {{ number_format($paginator->total()) }}
                {{ \Illuminate\Support\Str::plural('lead', $paginator->total()) }}
                @if ($search !== '')
                    matching “{{ $search }}”
                @endif
                @if ($this->hasActiveFilters())
                    with active filters
                @endif
            </p>

            @if ($paginator->isEmpty())
                <div class="leads-page__empty">
                    <div class="leads-page__empty-icon-wrap" aria-hidden="true">
                        <x-heroicon-o-phone-arrow-up-right class="leads-page__empty-icon" />
                    </div>
                    <h3 class="leads-page__empty-title">
                        {{ $this->hasActiveFilters() ? 'No leads match your filters.' : 'Nothing here yet' }}
                    </h3>
                    <p class="leads-page__empty-copy">
                        @if ($this->hasActiveFilters())
                            Try adjusting your filters or clear them to see all leads.
                        @else
                            Add therapists you have talked to or have phone numbers for, then follow up about subscribing.
                        @endif
                    </p>
                    @if (! $this->hasActiveFilters())
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--primary pcd-btn--section-edit leads-page__empty-cta"
                            x-on:click="createModalOpen = true"
                        >
                            <x-heroicon-o-plus class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                            <span class="pcd-btn__label">Add your first lead</span>
                        </button>
                    @endif
                </div>
            @else
                <div class="leads-page__table-wrap">
                    <x-loading.table-overlay wire:target="applyFilters,clearFilters,gotoPage,createLead,submitEditLeadFromClient,confirmDeleteLead" />
                    <table class="leads-page__table">
                        <thead>
                            <tr>
                                <th class="leads-page__col-name">Name</th>
                                <th>Phone</th>
                                <th>Status</th>
                                <th>Follow-up</th>
                                <th class="leads-page__col-notes">Notes</th>
                                <th class="leads-page__actions-col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($paginator as $lead)
                                @php
                                    $isOverdue = $lead->follow_up_date !== null
                                        && $lead->follow_up_date->isPast()
                                        && ! $lead->status->isTerminal();
                                @endphp
                                <tr wire:key="lead-row-{{ $lead->id }}" @class(['leads-page__row--overdue' => $isOverdue])>
                                    <td class="leads-page__col-name" data-label="Name">
                                        <strong>{{ $lead->name }}</strong>
                                        @if ($lead->source !== null)
                                            <span class="leads-page__source">{{ $lead->source->label() }}</span>
                                        @endif
                                    </td>
                                    <td data-label="Phone">
                                        <span class="leads-page__phone">@phoneDisplay($lead->phone)</span>
                                    </td>
                                    <td data-label="Status">
                                        <span @class([
                                            'leads-page__badge',
                                            'leads-page__badge--' . TherapistLeadStatusBadgeVariant::for($lead->status),
                                        ])>{{ $lead->status->label() }}</span>
                                    </td>
                                    <td data-label="Follow-up">
                                        @if ($lead->follow_up_date !== null)
                                            <span @class(['leads-page__follow-up', 'leads-page__follow-up--overdue' => $isOverdue])>
                                                {{ $lead->follow_up_date->format('M j, Y') }}
                                            </span>
                                        @else
                                            <span class="leads-page__muted">—</span>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-notes" data-label="Notes">
                                        @if (filled($lead->notes))
                                            <span class="leads-page__notes" title="{{ $lead->notes }}">
                                                {{ \Illuminate\Support\Str::limit($lead->notes, 80) }}
                                            </span>
                                        @else
                                            <span class="leads-page__muted">—</span>
                                        @endif
                                    </td>
                                    <td class="leads-page__actions-col" data-label="Actions">
                                        <div class="leads-page__row-actions" role="group" aria-label="Actions for {{ $lead->name }}">
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--edit"
                                                x-on:click="openEditById({{ (int) $lead->id }})"
                                                aria-label="Edit {{ $lead->name }}"
                                            >
                                                <x-heroicon-o-pencil class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--danger"
                                                x-on:click="openDeleteModal({{ (int) $lead->id }}, @js($lead->name))"
                                                aria-label="Delete {{ $lead->name }}"
                                            >
                                                <x-heroicon-o-trash class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($paginator->isNotEmpty())
            <section
                class="leads-page__pagination"
                aria-label="Pagination"
                wire:key="leads-pagination-{{ $paginator->currentPage() }}"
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
                    label="leads"
                />
            </section>
        @endif

        @include('filament.admin.pages.partials.create-lead-modal')

        <div wire:ignore>
            @include('filament.admin.pages.partials.edit-lead-modal')
            @include('filament.admin.pages.partials.delete-lead-confirm')
        </div>
    </div>
</x-filament::page>
