@php
    use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
    use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactLinks;
    use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadStatusBadgeVariant;
    use App\Domains\Patients\Support\PhoneDisplayFormatter;
    use Illuminate\Support\Str;

    $leadsCssVer = @filemtime(public_path('css/filament/Admin/Pages/leads.css')) ?: time();
    $paginator = $this->leads;
    $stats = $this->stats;
    $contactLinks = app(TherapistLeadContactLinks::class);
    $notesPreviewLength = max(1, (int) config('therapist_leads.notes_preview_length', 80));
    $today = today();
    $selectedCount = count($selectedIds);

    $currentLeadsPage = $paginator->currentPage();
    $lastLeadsPage = $paginator->lastPage();
    $pageWindowStart = max(1, min($currentLeadsPage - 2, $lastLeadsPage - 4));
    $pageWindowEnd = min($lastLeadsPage, $pageWindowStart + 4);
    $leadsPages = $lastLeadsPage > 1 ? range($pageWindowStart, $pageWindowEnd) : [];

    $phoneFormatter = app(PhoneDisplayFormatter::class);

    $leadRowsById = $paginator
        ->getCollection()
        ->mapWithKeys(static function (TherapistLead $lead) use ($contactLinks, $phoneFormatter, $today): array {
            return [
                (string) $lead->id => [
                    'id' => (int) $lead->id,
                    'name' => (string) $lead->name,
                    'phone' => (string) ($lead->phone ?? ''),
                    'instagram_handle' => (string) ($lead->instagram_handle ?? ''),
                    'status' => $lead->status->value,
                    'source' => $lead->source?->value ?? '',
                    'type' => $lead->type?->value ?? '',
                    'city' => (string) ($lead->city ?? ''),
                    'region' => (string) ($lead->region ?? ''),
                    'website' => (string) ($lead->website ?? ''),
                    'followers' => $lead->followers !== null ? (string) $lead->followers : '',
                    'found_at' => $lead->found_at?->format('Y-m-d') ?? '',
                    'follow_up_date' => $lead->follow_up_date?->format('Y-m-d') ?? '',
                    'notes' => (string) ($lead->notes ?? ''),
                    'details' => [
                        'type_label' => $lead->type?->label() ?? '',
                        'status_label' => $lead->status->label(),
                        'source_label' => $lead->source?->label() ?? '',
                        'phone_display' => filled($lead->phone) ? $phoneFormatter->format((string) $lead->phone) : '',
                        'whatsapp_url' => $contactLinks->whatsappUrl($lead) ?? '',
                        'instagram_url' => $contactLinks->instagramUrl($lead) ?? '',
                        'website_url' => $contactLinks->websiteUrl($lead) ?? '',
                        'followers_display' => $lead->followers !== null ? number_format($lead->followers) : '',
                        'follow_up_display' => $lead->follow_up_date?->format('M j, Y') ?? '',
                        'is_overdue' => $lead->follow_up_date !== null
                            && $lead->follow_up_date->lt($today)
                            && ! $lead->status->isTerminal(),
                        'last_contacted_display' => $lead->last_contacted_at?->format('M j, Y g:i A') ?? '',
                        'found_display' => $lead->found_at?->format('M j, Y') ?? '',
                        'import_batch' => (string) ($lead->import_batch ?? ''),
                        'external_id' => (string) ($lead->external_id ?? ''),
                        'linked_account' => $lead->converted_user_id !== null
                            ? 'Linked to a therapist account (user ID '.$lead->converted_user_id.')'
                            : '',
                        'created_display' => $lead->created_at?->format('M j, Y g:i A') ?? '',
                        'updated_display' => $lead->updated_at?->format('M j, Y g:i A') ?? '',
                    ],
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
        wire:key="therapist-leads-rows-{{ $paginator->pluck('id')->join('-') }}-{{ $paginator->currentPage() }}-{{ md5(json_encode($leadRowsById)) }}"
    >@json($leadRowsById)</script>

    <div
        class="leads-page"
        x-data="{
            createModalOpen: false,
            editModalOpen: false,
            detailsModalOpen: false,
            viewingLead: null,
            deleteModalOpen: false,
            importModalOpen: false,
            bulkDeleteModalOpen: false,
            leadCreateSubmitting: false,
            leadEditSubmitting: false,
            leadDeleteSubmitting: false,
            bulkDeleteSubmitting: false,
            editingLeadIdLocal: null,
            pendingDeleteLeadId: null,
            pendingDeleteLeadName: '',
            editErrors: {},
            editDraft: {},
            rowsById: {},
            blankDraft() {
                return {
                    name: '',
                    phone: '',
                    instagram_handle: '',
                    status: 'not_contacted',
                    source: '',
                    type: '',
                    city: '',
                    region: '',
                    website: '',
                    followers: '',
                    found_at: '',
                    follow_up_date: '',
                    notes: '',
                };
            },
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
                this.editErrors = {};
                this.editDraft = this.blankDraft();
            },
            openEditById(id) {
                var row = this.rowsById[String(id)];
                if (!row) {
                    return;
                }
                var draft = this.blankDraft();
                Object.keys(draft).forEach((key) => {
                    draft[key] = String(row[key] ?? draft[key]);
                });
                this.editingLeadIdLocal = Number(row.id);
                this.editErrors = {};
                this.editDraft = draft;
                this.editModalOpen = true;
            },
            openDetailsById(id) {
                var row = this.rowsById[String(id)];
                if (!row) {
                    return;
                }
                this.viewingLead = row;
                this.detailsModalOpen = true;
            },
            closeDetailsModal() {
                this.detailsModalOpen = false;
                this.viewingLead = null;
            },
            editFromDetails() {
                var id = this.viewingLead?.id;
                this.closeDetailsModal();
                if (id) {
                    this.openEditById(id);
                }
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
            openDeleteModal(id) {
                var row = this.rowsById[String(id)];
                this.pendingDeleteLeadId = Number(id);
                this.pendingDeleteLeadName = row ? String(row.name ?? '') : '';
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
            closeImportModal() {
                this.importModalOpen = false;
                $wire.resetImport();
            },
            closeBulkDeleteModal() {
                if (this.bulkDeleteSubmitting) {
                    return;
                }
                this.bulkDeleteModalOpen = false;
            },
            closeBulkDeleteModalFromServer() {
                this.bulkDeleteModalOpen = false;
                this.bulkDeleteSubmitting = false;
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
                this.editErrors = {};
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
            confirmBulkDelete() {
                if (this.bulkDeleteSubmitting) {
                    return;
                }
                this.bulkDeleteSubmitting = true;
                $wire.bulkDeleteSelected().finally(() => { this.bulkDeleteSubmitting = false; });
            },
        }"
        x-init="
            editDraft = blankDraft();
            syncRowsById();
            const onLeadRowsUpdated = () => syncRowsById();
            document.addEventListener('livewire:morph.updated', onLeadRowsUpdated);
            document.addEventListener('livewire:navigated', onLeadRowsUpdated);
        "
        x-on:close-create-lead-modal.window="closeCreateLeadModalFromServer()"
        x-on:close-edit-lead-modal.window="closeEditLeadModalFromServer()"
        x-on:close-delete-lead-modal.window="closeDeleteLeadModalFromServer()"
        x-on:close-bulk-delete-modal.window="closeBulkDeleteModalFromServer()"
        x-on:lead-edit-errors.window="editErrors = $event.detail.errors || {}"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen || deleteModalOpen || importModalOpen || bulkDeleteModalOpen) ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="Leads"
            subtitle="Track therapists to follow up about subscribing."
        >
            <x-slot:actions>
                <div class="leads-page__header-actions">
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                        x-on:click="importModalOpen = true"
                    >
                        <x-heroicon-o-arrow-up-tray class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                        <span class="pcd-btn__label">Import leads</span>
                    </button>
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                        x-on:click="createModalOpen = true"
                    >
                        <x-heroicon-o-plus class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                        <span class="pcd-btn__label">Add lead</span>
                    </button>
                </div>
            </x-slot:actions>
        </x-ui.admin-page-header>

        @include('filament.admin.pages.partials.leads-stat-cards', ['stats' => $stats, 'activeCard' => $this->activeCard()])

        <section class="leads-page__panel" aria-label="Therapist leads">
            <div class="leads-page__toolbar" role="search" aria-label="Lead filters">
                <div class="leads-page__filters">
                    <div class="leads-page__filter leads-page__filter--search">
                        <label class="leads-page__label" for="leads-search">Search</label>
                        <input
                            id="leads-search"
                            type="search"
                            class="leads-page__input"
                            placeholder="Name, phone, Instagram or city"
                            maxlength="120"
                            wire:model.live.debounce.300ms="search"
                        >
                    </div>

                    <div class="leads-page__filter">
                        <label class="leads-page__label" for="leads-status">Status</label>
                        <select id="leads-status" class="leads-page__select" wire:model.live="status">
                            <option value="all">All statuses</option>
                            @foreach ($this->statusOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="leads-page__filter">
                        <label class="leads-page__label" for="leads-source">Source</label>
                        <select id="leads-source" class="leads-page__select" wire:model.live="source">
                            <option value="all">All sources</option>
                            @foreach ($this->sourceOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="leads-page__filter">
                        <label class="leads-page__label" for="leads-type">Type</label>
                        <select id="leads-type" class="leads-page__select" wire:model.live="type">
                            <option value="all">All types</option>
                            @foreach ($this->typeOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="leads-page__filter">
                        <label class="leads-page__label" for="leads-region">Region</label>
                        <select id="leads-region" class="leads-page__select" wire:model.live="region">
                            <option value="all">All regions</option>
                            @foreach ($this->regionOptions as $regionOption)
                                <option value="{{ $regionOption }}">{{ $regionOption }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="leads-page__filter">
                        <label class="leads-page__label" for="leads-import-batch">Import batch</label>
                        <select id="leads-import-batch" class="leads-page__select" wire:model.live="importBatch">
                            <option value="all">All batches</option>
                            @foreach ($this->importBatchOptions as $batchOption)
                                <option value="{{ $batchOption }}">{{ $batchOption }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="leads-page__filter">
                        <label class="leads-page__label" for="leads-contact-method">Contact</label>
                        <select id="leads-contact-method" class="leads-page__select" wire:model.live="contactMethod">
                            <option value="all">Any contact</option>
                            @foreach ($this->contactMethodOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="leads-page__filter">
                        <span class="leads-page__label" aria-hidden="true">Follow-up</span>
                        <label class="leads-page__checkbox-control" for="leads-overdue">
                            <input id="leads-overdue" type="checkbox" wire:model.live="overdueOnly">
                            <span>Overdue only</span>
                        </label>
                    </div>

                    <div class="leads-page__filter leads-page__filter--actions">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                            wire:click="clearFilters"
                            wire:loading.attr="disabled"
                            wire:target="clearFilters"
                            @disabled(! $this->hasActiveFilters())
                        >
                            <span class="pcd-btn__label">Clear filters</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="leads-page__list-heading">
                <p class="leads-page__summary" aria-live="polite">
                    {{ number_format($paginator->total()) }}
                    {{ Str::plural('lead', $paginator->total()) }}
                    @if ($search !== '')
                        matching "{{ $search }}"
                    @endif
                    @if ($this->hasActiveFilters())
                        with active filters
                    @endif
                </p>
                <label class="leads-page__per-page" for="leads-per-page">
                    <span>Per page</span>
                    <select id="leads-per-page" class="leads-page__select" wire:model.live="perPage">
                        @foreach ($this->perPageOptions as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            @if ($paginator->isEmpty())
                <x-ui.empty-state
                    :title="$this->hasActiveFilters() ? 'No leads match your filters.' : 'Nothing here yet'"
                    :description="$this->hasActiveFilters()
                        ? 'Try adjusting your filters or clear them to see all leads.'
                        : 'Add therapists you have talked to, or import the weekly lead file.'"
                    icon="phone-arrow-up-right"
                >
                    @if (! $this->hasActiveFilters())
                        <x-slot:actions>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                                x-on:click="createModalOpen = true"
                            >
                                <x-heroicon-o-plus class="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                                <span class="pcd-btn__label">Add your first lead</span>
                            </button>
                        </x-slot:actions>
                    @endif
                </x-ui.empty-state>
            @else
                <div class="leads-page__table-wrap" role="region" aria-label="Leads table" tabindex="0">
                    <x-loading.table-overlay wire:target="search,status,source,type,region,importBatch,contactMethod,overdueOnly,clearFilters,filterByCard,sortBy,goToLeadsPage,perPage,createLead,submitEditLeadFromClient,confirmDeleteLead,bulkDeleteSelected,confirmImport" />
                    <table class="leads-page__table">
                        <caption class="leads-page__sr-only">Therapist leads. Column headers with buttons sort the list.</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="leads-page__col-select">
                                    <label class="leads-page__check" for="leads-select-page">
                                        <input id="leads-select-page" type="checkbox" wire:model.live="selectPage">
                                        <span class="leads-page__sr-only">Select all leads on this page</span>
                                    </label>
                                </th>
                                <th scope="col" class="leads-page__col-number">No.</th>
                                @include('filament.admin.pages.partials.leads-sort-header', ['column' => 'name', 'label' => 'Name'])
                                <th scope="col">Location</th>
                                <th scope="col">Contact</th>
                                <th scope="col">Source</th>
                                @include('filament.admin.pages.partials.leads-sort-header', ['column' => 'followers', 'label' => 'Followers'])
                                @include('filament.admin.pages.partials.leads-sort-header', ['column' => 'status', 'label' => 'Status'])
                                @include('filament.admin.pages.partials.leads-sort-header', ['column' => 'follow_up_date', 'label' => 'Follow-up'])
                                <th scope="col" class="leads-page__col-notes">Notes</th>
                                @include('filament.admin.pages.partials.leads-sort-header', ['column' => 'found_at', 'label' => 'Found'])
                                <th scope="col" class="leads-page__col-actions"><span class="leads-page__sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($paginator as $lead)
                                @php
                                    $leadId = (int) $lead->id;
                                    $rowNumber = (($currentLeadsPage - 1) * $paginator->perPage()) + $loop->index + 1;
                                    $isOverdue = $lead->follow_up_date !== null
                                        && $lead->follow_up_date->lt($today)
                                        && ! $lead->status->isTerminal();
                                    $whatsappUrl = $contactLinks->whatsappUrl($lead);
                                    $instagramUrl = $contactLinks->instagramUrl($lead);
                                    $websiteUrl = $contactLinks->websiteUrl($lead);
                                    $location = collect([$lead->city, $lead->region])->filter(fn ($part) => filled($part))->unique()->implode(', ');
                                    $followUpValue = $lead->follow_up_date?->format('Y-m-d') ?? '';
                                    $isSelected = in_array($leadId, $selectedIds, true);
                                @endphp
                                <tr
                                    wire:key="lead-row-{{ $leadId }}"
                                    @class([
                                        'leads-page__row',
                                        'leads-page__row--overdue' => $isOverdue,
                                        'leads-page__row--selected' => $isSelected,
                                    ])
                                >
                                    <td class="leads-page__col-select" data-label="Select">
                                        <label class="leads-page__check" for="lead-select-{{ $leadId }}">
                                            <input
                                                id="lead-select-{{ $leadId }}"
                                                type="checkbox"
                                                value="{{ $leadId }}"
                                                wire:model.live="selectedIds"
                                            >
                                            <span class="leads-page__sr-only">Select {{ $lead->name }}</span>
                                        </label>
                                    </td>
                                    <td class="leads-page__col-number" data-label="No.">{{ number_format($rowNumber) }}</td>
                                    <td class="leads-page__col-name" data-label="Name">
                                        <strong class="leads-page__name">{{ $lead->name }}</strong>
                                        @if ($lead->type !== null)
                                            <span class="leads-page__subtle">{{ $lead->type->label() }}</span>
                                        @endif
                                    </td>
                                    <td data-label="Location">
                                        @if ($location !== '')
                                            {{ $location }}
                                        @else
                                            <span class="leads-page__muted">-</span>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-contact" data-label="Contact">
                                        <div class="leads-page__contact">
                                            @if (filled($lead->phone))
                                                <span class="leads-page__phone">@phoneDisplay($lead->phone)</span>
                                            @endif
                                            @if (filled($lead->instagram_handle))
                                                <span class="leads-page__handle">{{ '@'.$lead->instagram_handle }}</span>
                                            @endif
                                            @if ($whatsappUrl !== null || $instagramUrl !== null || $websiteUrl !== null)
                                                <span class="leads-page__contact-links">
                                                    @if ($whatsappUrl !== null)
                                                        <a
                                                            class="leads-page__contact-link leads-page__contact-link--whatsapp"
                                                            title="WhatsApp"
                                                            href="{{ $whatsappUrl }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            aria-label="Message {{ $lead->name }} on WhatsApp (opens in a new tab)"
                                                        >
                                                            <x-heroicon-o-chat-bubble-left-right class="leads-page__contact-icon" aria-hidden="true" />
                                                        </a>
                                                    @endif
                                                    @if ($instagramUrl !== null)
                                                        <a
                                                            class="leads-page__contact-link"
                                                            title="{{ '@'.$lead->instagram_handle }} on Instagram"
                                                            href="{{ $instagramUrl }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            aria-label="Instagram profile {{ '@'.$lead->instagram_handle }} of {{ $lead->name }} (opens in a new tab)"
                                                        >
                                                            <x-heroicon-o-camera class="leads-page__contact-icon" aria-hidden="true" />
                                                        </a>
                                                    @endif
                                                    @if ($websiteUrl !== null)
                                                        <a
                                                            class="leads-page__contact-link"
                                                            title="Website"
                                                            href="{{ $websiteUrl }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            aria-label="Website of {{ $lead->name }} (opens in a new tab)"
                                                        >
                                                            <x-heroicon-o-globe-alt class="leads-page__contact-icon" aria-hidden="true" />
                                                        </a>
                                                    @endif
                                                </span>
                                            @endif
                                            @if (blank($lead->phone) && $whatsappUrl === null && $instagramUrl === null && $websiteUrl === null)
                                                <span class="leads-page__muted">-</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td data-label="Source">
                                        @if ($lead->source !== null)
                                            {{ $lead->source->label() }}
                                        @else
                                            <span class="leads-page__muted">Not specified</span>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-number-value" data-label="Followers">
                                        @if ($lead->followers !== null)
                                            {{ number_format($lead->followers) }}
                                        @else
                                            <span class="leads-page__muted">-</span>
                                        @endif
                                    </td>
                                    <td data-label="Status">
                                        <label class="leads-page__sr-only" for="lead-status-{{ $leadId }}">Status for {{ $lead->name }}</label>
                                        <select
                                            id="lead-status-{{ $leadId }}"
                                            wire:key="lead-status-{{ $leadId }}-{{ $lead->status->value }}"
                                            @class([
                                                'leads-page__inline-select',
                                                'leads-page__inline-select--' . TherapistLeadStatusBadgeVariant::for($lead->status),
                                            ])
                                            wire:change="updateLeadStatus({{ $leadId }}, $event.target.value)"
                                        >
                                            @foreach ($this->statusOptions as $value => $label)
                                                <option value="{{ $value }}" @selected($lead->status->value === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td data-label="Follow-up">
                                        <label class="leads-page__sr-only" for="lead-follow-up-{{ $leadId }}">Follow-up date for {{ $lead->name }}</label>
                                        <input
                                            id="lead-follow-up-{{ $leadId }}"
                                            type="date"
                                            wire:key="lead-follow-up-{{ $leadId }}-{{ $followUpValue }}"
                                            @class(['leads-page__inline-date', 'leads-page__inline-date--overdue' => $isOverdue])
                                            value="{{ $followUpValue }}"
                                            wire:change="updateLeadFollowUp({{ $leadId }}, $event.target.value)"
                                        >
                                        @if ($isOverdue)
                                            <span class="leads-page__overdue-note">Overdue</span>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-notes" data-label="Notes">
                                        @if (filled($lead->notes))
                                            <span class="leads-page__notes" title="{{ $lead->notes }}">{{ Str::limit($lead->notes, $notesPreviewLength) }}</span>
                                        @else
                                            <span class="leads-page__muted">-</span>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-found" data-label="Found">
                                        @if ($lead->found_at !== null)
                                            <time datetime="{{ $lead->found_at->format('Y-m-d') }}">{{ $lead->found_at->format('M j, Y') }}</time>
                                        @else
                                            <span class="leads-page__muted">-</span>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-actions" data-label="Actions">
                                        <div class="leads-page__row-actions" role="group" aria-label="Actions for {{ $lead->name }}">
                                            <button
                                                type="button"
                                                class="pcd-icon-btn"
                                                x-on:click="openDetailsById({{ $leadId }})"
                                                aria-label="View details for {{ $lead->name }}"
                                            >
                                                <x-heroicon-o-eye class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--edit"
                                                x-on:click="openEditById({{ $leadId }})"
                                                aria-label="Edit {{ $lead->name }}"
                                            >
                                                <x-heroicon-o-pencil class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--danger"
                                                x-on:click="openDeleteModal({{ $leadId }})"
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

                <nav class="leads-page__pagination" aria-label="Leads pagination">
                    <p class="leads-page__pagination-summary" aria-live="polite">
                        Showing {{ number_format($paginator->firstItem()) }} to {{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }} {{ Str::plural('lead', $paginator->total()) }}
                    </p>
                    @if ($paginator->hasPages())
                        <div class="leads-page__pagination-controls">
                            <button type="button" wire:click="goToLeadsPage({{ max(1, $currentLeadsPage - 1) }})" @disabled($paginator->onFirstPage()) aria-label="Previous page">Previous</button>
                            @foreach ($leadsPages as $page)
                                <button
                                    type="button"
                                    wire:click="goToLeadsPage({{ $page }})"
                                    aria-label="Page {{ $page }}"
                                    @if ($page === $currentLeadsPage) aria-current="page" @endif
                                >{{ $page }}</button>
                            @endforeach
                            <button type="button" wire:click="goToLeadsPage({{ min($lastLeadsPage, $currentLeadsPage + 1) }})" @disabled(! $paginator->hasMorePages()) aria-label="Next page">Next</button>
                        </div>
                    @endif
                </nav>
            @endif
        </section>

        @if ($selectedCount > 0)
            @include('filament.admin.pages.partials.leads-bulk-bar', ['selectedCount' => $selectedCount])
        @endif

        @include('filament.admin.pages.partials.create-lead-modal')
        @include('filament.admin.pages.partials.import-leads-modal')
        @include('filament.admin.pages.partials.bulk-delete-leads-confirm', ['selectedCount' => $selectedCount])

        <div wire:ignore>
            @include('filament.admin.pages.partials.lead-details-modal')
            @include('filament.admin.pages.partials.edit-lead-modal')
            @include('filament.admin.pages.partials.delete-lead-confirm')
        </div>
    </div>
</x-filament::page>
