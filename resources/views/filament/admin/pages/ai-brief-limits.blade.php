@php
    $cssVer = @filemtime(public_path('css/filament/Admin/Pages/ai-brief-limits.css')) ?: time();
    $paginator = $rows;
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/ai-brief-limits.css') }}?v={{ $cssVer }}" rel="stylesheet">
    @endpush

    <script
        type="application/json"
        id="ai-brief-limit-rows-payload"
        wire:key="ai-brief-limit-rows-{{ $paginator->currentPage() }}-{{ md5(json_encode($rowPayload)) }}"
    >@json($rowPayload)</script>

    <div
        class="ai-brief-limits"
        x-data="{
            createModalOpen: false,
            editModalOpen: false,
            toggleModalOpen: false,
            createSubmitting: false,
            editSubmitting: false,
            toggleSubmitting: false,
            editDraft: { id: '', requestLimit: '', minLimit: 1, therapistName: '' },
            toggleDraft: { id: '', therapistName: '', status: 'active' },
            rowsById: {},
            syncRowsById() {
                var el = document.getElementById('ai-brief-limit-rows-payload');
                if (!el || !el.textContent) {
                    return;
                }
                try {
                    this.rowsById = JSON.parse(el.textContent);
                } catch (error) {
                    // keep existing map
                }
            },
            closeCreateModal() {
                if (this.createSubmitting) {
                    return;
                }
                this.createModalOpen = false;
                $wire.resetCreateForm();
            },
            closeCreateModalFromServer() {
                this.createModalOpen = false;
                this.createSubmitting = false;
            },
            closeEditModal() {
                if (this.editSubmitting) {
                    return;
                }
                this.editModalOpen = false;
                this.editDraft = { id: '', requestLimit: '', minLimit: 1, therapistName: '' };
                $wire.resetEditForm();
            },
            closeEditModalFromServer() {
                this.editModalOpen = false;
                this.editSubmitting = false;
                this.editDraft = { id: '', requestLimit: '', minLimit: 1, therapistName: '' };
            },
            openEdit(id) {
                var row = this.rowsById[id];
                if (!row) {
                    return;
                }
                this.editDraft = {
                    id: String(row.id),
                    requestLimit: String(row.request_limit),
                    minLimit: Number(row.min_limit || 1),
                    therapistName: String(row.therapist_name || ''),
                };
                this.editModalOpen = true;
            },
            openToggle(id) {
                var row = this.rowsById[id];
                if (!row) {
                    return;
                }
                this.toggleDraft = {
                    id: String(row.id),
                    therapistName: String(row.therapist_name || ''),
                    status: String(row.status || 'active'),
                };
                this.toggleModalOpen = true;
            },
            closeToggleModal() {
                if (this.toggleSubmitting) {
                    return;
                }
                this.toggleModalOpen = false;
                this.toggleDraft = { id: '', therapistName: '', status: 'active' };
            },
            closeToggleModalFromServer() {
                this.toggleModalOpen = false;
                this.toggleSubmitting = false;
                this.toggleDraft = { id: '', therapistName: '', status: 'active' };
            },
            submitCreate(formEl) {
                if (this.createSubmitting || !formEl?.reportValidity()) {
                    return;
                }
                this.createSubmitting = true;
                $wire.createLimit().finally(() => { this.createSubmitting = false; });
            },
            submitEdit(formEl) {
                if (this.editSubmitting || !formEl?.reportValidity() || !this.editDraft.id) {
                    return;
                }
                this.editSubmitting = true;
                $wire.updateLimitFromClient({
                    id: this.editDraft.id,
                    requestLimit: this.editDraft.requestLimit,
                }).finally(() => { this.editSubmitting = false; });
            },
            confirmToggle() {
                if (this.toggleSubmitting || !this.toggleDraft.id) {
                    return;
                }
                this.toggleSubmitting = true;
                $wire.toggleStatus(this.toggleDraft.id).finally(() => { this.toggleSubmitting = false; });
            },
        }"
        x-init="
            syncRowsById();
            const onRowsUpdated = () => syncRowsById();
            document.addEventListener('livewire:navigated', onRowsUpdated);
        "
        x-on:close-create-brief-limit-modal.window="closeCreateModalFromServer()"
        x-on:close-edit-brief-limit-modal.window="closeEditModalFromServer()"
        x-on:close-toggle-brief-limit-modal.window="closeToggleModalFromServer()"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen || toggleModalOpen) ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="AI Brief Limits"
            subtitle="Grant case brief access, set a request limit, and turn it on or off per therapist."
        >
            <x-slot:actions>
                <button
                    type="button"
                    class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                    x-on:click="createModalOpen = true"
                >
                    <x-heroicon-o-plus class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                    <span class="pcd-btn__label">Add access</span>
                </button>
            </x-slot:actions>
        </x-ui.admin-page-header>

        <section class="ai-brief-limits__panel tl-loading-table-anchor" aria-label="Case brief limits">
            <div class="ai-brief-limits__toolbar" role="search" aria-label="Limit filters">
                <div class="ai-brief-limits__filterbar">
                    <div class="ai-brief-limits__filterbar-left">
                        <div class="ai-brief-limits__filterbar-search">
                            <label class="ai-brief-limits__label" for="brief-limit-search">Search</label>
                            <input
                                id="brief-limit-search"
                                type="search"
                                class="ai-brief-limits__input"
                                placeholder="Therapist name or email…"
                                wire:model.live.debounce.300ms="draftSearch"
                                x-on:keydown.enter.prevent="$wire.applyFilters()"
                            >
                        </div>
                        <div class="ai-brief-limits__filterbar-filter">
                            <label class="ai-brief-limits__label" for="brief-limit-status">Status</label>
                            <select id="brief-limit-status" class="ai-brief-limits__select" wire:model.live="draftStatus">
                                <option value="all">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="ai-brief-limits__filterbar-actions">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                            wire:click="applyFilters"
                            wire:loading.attr="disabled"
                            wire:target="applyFilters,clearFilters"
                        >
                            <span class="pcd-btn__label">Apply</span>
                        </button>
                        @if ($this->hasActiveFilters())
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                wire:click="clearFilters"
                                wire:loading.attr="disabled"
                                wire:target="applyFilters,clearFilters"
                            >
                                <span class="pcd-btn__label">Clear</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>

            <p class="ai-brief-limits__summary" aria-live="polite">
                {{ number_format($paginator->total()) }}
                {{ \Illuminate\Support\Str::plural('therapist', $paginator->total()) }}
                @if ($this->hasActiveFilters())
                    with active filters
                @endif
            </p>

            @if ($paginator->isEmpty())
                <x-ui.empty-state
                    :title="$this->hasActiveFilters() ? 'No therapists match your filters' : 'No case brief access yet'"
                    :description="$this->hasActiveFilters()
                        ? 'Try a different name or clear the status filter.'
                        : 'Add a therapist to give them the sidebar meter and case brief button.'"
                    icon="sparkles"
                >
                    @if (! $this->hasActiveFilters())
                        <x-slot:actions>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                                x-on:click="createModalOpen = true"
                            >
                                <x-heroicon-o-plus class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                                <span class="pcd-btn__label">Add access</span>
                            </button>
                        </x-slot:actions>
                    @endif
                </x-ui.empty-state>
            @else
                <div class="ai-brief-limits__table-wrap">
                    <x-loading.table-overlay target="applyFilters,clearFilters,gotoPage,createLimit,updateLimitFromClient,toggleStatus" />
                    <table class="ai-brief-limits__table">
                        <thead>
                            <tr>
                                <th>Therapist</th>
                                <th>Usage</th>
                                <th>Status</th>
                                <th class="ai-brief-limits__actions-col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($paginator as $row)
                                <tr wire:key="brief-limit-{{ $row->id }}">
                                    <td>
                                        <span class="ai-brief-limits__name">{{ $row->therapistName }}</span>
                                        <span class="ai-brief-limits__email">{{ $row->therapistEmail }}</span>
                                    </td>
                                    <td>
                                        <span class="ai-brief-limits__usage">{{ $row->used }} / {{ $row->requestLimit }}</span>
                                    </td>
                                    <td>
                                        <span @class([
                                            'ai-brief-limits__badge',
                                            'ai-brief-limits__badge--'.$row->status,
                                        ])>{{ $row->statusLabel }}</span>
                                    </td>
                                    <td class="ai-brief-limits__actions-col">
                                        <div class="ai-brief-limits__row-actions">
                                            <button
                                                type="button"
                                                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                                x-on:click="openEdit(@js($row->id))"
                                            >
                                                <span class="pcd-btn__label">Edit</span>
                                            </button>
                                            <button
                                                type="button"
                                                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                                x-on:click="openToggle(@js($row->id))"
                                            >
                                                <span class="pcd-btn__label">{{ $row->status === 'active' ? 'Deactivate' : 'Activate' }}</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($paginator->hasPages())
                    <div class="ai-brief-limits__pagination">
                        {{ $paginator->links() }}
                    </div>
                @endif
            @endif
        </section>

        @include('filament.admin.pages.partials.create-ai-brief-limit-modal')
        @include('filament.admin.pages.partials.edit-ai-brief-limit-modal')

        <x-confirm-modal
            title="Change access"
            alpine-show="toggleModalOpen"
            lock-when="toggleSubmitting"
            alpine-close-method="closeToggleModal"
            dialog-id="toggle-ai-brief-limit-modal"
        >
            <p
                class="tm-confirm-text"
                x-text="toggleDraft.status === 'active'
                    ? 'Deactivate case brief access for ' + toggleDraft.therapistName + '? The sidebar meter and case brief button will hide.'
                    : 'Activate case brief access for ' + toggleDraft.therapistName + '?'"
            ></p>
            <x-slot name="footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="toggleSubmitting"
                    x-on:click="closeToggleModal()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-bind:disabled="toggleSubmitting"
                    x-on:click="confirmToggle()"
                >
                    <x-loading.busy-button
                        alpine-busy="toggleSubmitting"
                        idle-label="Confirm"
                        busy-label="Saving…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>
    </div>
</x-filament::page>
