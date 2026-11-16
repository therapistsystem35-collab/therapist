@php
    use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
    use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactLinks;
    use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadStatusBadgeVariant;
    use App\Domains\Patients\Support\PhoneDisplayFormatter;
    use Illuminate\Support\Number;
    use Illuminate\Support\Str;

    $leadsCssVer = @filemtime(public_path('css/filament/Admin/Pages/leads.css')) ?: time();
    $paginator = $this->leads;
    $stats = $this->stats;
    $contactLinks = app(TherapistLeadContactLinks::class);
    $phoneFormatter = app(PhoneDisplayFormatter::class);
    $notesPreviewLength = max(1, (int) config('therapist_leads.notes_preview_length', 80));
    $today = today();
    $selectedCount = count($selectedIds);

    $currentLeadsPage = $paginator->currentPage();
    $lastLeadsPage = $paginator->lastPage();
    $pageWindowStart = max(1, min($currentLeadsPage - 2, $lastLeadsPage - 4));
    $pageWindowEnd = min($lastLeadsPage, $pageWindowStart + 4);
    $leadsPages = $lastLeadsPage > 1 ? range($pageWindowStart, $pageWindowEnd) : [];

    $joinParts = static fn (array $parts, string $glue): string => collect($parts)
        ->map(static fn ($part): string => trim((string) $part))
        ->filter(static fn (string $part): bool => $part !== '')
        ->unique()
        ->implode($glue);

    /*
     * One presentation record per lead on this page. The table reads it while rendering; the
     * details drawer reads the same values from the JSON payload below (x-text only).
     */
    $leadViews = $paginator
        ->getCollection()
        ->mapWithKeys(static function (TherapistLead $lead) use ($contactLinks, $phoneFormatter, $today, $joinParts): array {
            $phoneDisplay = filled($lead->phone) ? $phoneFormatter->format((string) $lead->phone) : '';
            $handle = filled($lead->instagram_handle) ? '@'.$lead->instagram_handle : '';
            $location = $joinParts([$lead->city, $lead->region], ', ');
            $missing = collect([
                'type' => $lead->type === null,
                'city' => blank($lead->city),
                'region' => blank($lead->region),
                'source' => $lead->source === null,
                'phone' => blank($lead->phone),
                'Instagram' => blank($lead->instagram_handle),
                'email' => blank($lead->email),
                'website' => blank($lead->website),
                'followers' => $lead->followers === null,
                'found date' => $lead->found_at === null,
            ])->filter()->keys()->all();

            return [
                (string) $lead->id => [
                    'is_overdue' => $lead->follow_up_date !== null
                        && $lead->follow_up_date->lt($today)
                        && ! $lead->status->isTerminal(),
                    'phone_display' => $phoneDisplay,
                    'contact_text' => $phoneDisplay !== '' ? $phoneDisplay : ($handle !== '' ? $handle : (string) ($lead->email ?? '')),
                    'handle' => $handle,
                    'location' => $location,
                    'table_meta' => $joinParts([$lead->type?->label(), $lead->city, $lead->region], ' · '),
                    'drawer_meta' => $joinParts([$lead->type?->label(), $location], ' · '),
                    'source_meta' => $joinParts([
                        $lead->followers !== null ? Str::lower((string) Number::abbreviate($lead->followers, maxPrecision: 1)).' followers' : '',
                        $lead->found_at !== null ? 'Found '.$lead->found_at->format('j M Y') : '',
                    ], ' · '),
                    'whatsapp_url' => $contactLinks->whatsappUrl($lead) ?? '',
                    'instagram_url' => $contactLinks->instagramUrl($lead) ?? '',
                    'email_url' => $contactLinks->emailUrl($lead) ?? '',
                    'website_url' => $contactLinks->websiteUrl($lead) ?? '',
                    'tel_url' => $contactLinks->telUrl($lead) ?? '',
                    'missing_display' => $missing !== [] ? 'Not recorded: '.implode(', ', $missing) : '',
                    'record_line' => $joinParts([
                        filled($lead->import_batch) ? 'Imported from batch '.$lead->import_batch : '',
                        filled($lead->external_id) ? 'File ID '.$lead->external_id : '',
                        $lead->created_at !== null ? 'Added '.$lead->created_at->format('j M Y') : '',
                        $lead->updated_at !== null ? 'Updated '.$lead->updated_at->format('j M Y') : '',
                    ], ' · '),
                ],
            ];
        })
        ->all();

    $leadRowsById = $paginator
        ->getCollection()
        ->mapWithKeys(static function (TherapistLead $lead) use ($leadViews): array {
            $view = $leadViews[(string) $lead->id];

            return [
                (string) $lead->id => [
                    'id' => (int) $lead->id,
                    'name' => (string) $lead->name,
                    'phone' => (string) ($lead->phone ?? ''),
                    'instagram_handle' => (string) ($lead->instagram_handle ?? ''),
                    'email' => (string) ($lead->email ?? ''),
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
                        'meta_line' => $view['drawer_meta'],
                        'status_label' => $lead->status->label(),
                        'status_variant' => TherapistLeadStatusBadgeVariant::for($lead->status),
                        'source_label' => $lead->source?->label() ?? '',
                        'phone_display' => $view['phone_display'],
                        'whatsapp_url' => $view['whatsapp_url'],
                        'instagram_url' => $view['instagram_url'],
                        'email_url' => $view['email_url'],
                        'website_url' => $view['website_url'],
                        'tel_url' => $view['tel_url'],
                        'followers_display' => $lead->followers !== null ? number_format($lead->followers) : '',
                        'follow_up_display' => $lead->follow_up_date?->format('j M Y') ?? '',
                        'is_overdue' => $view['is_overdue'],
                        'last_contacted_display' => $lead->last_contacted_at?->format('j M Y, g:i A') ?? '',
                        'found_display' => $lead->found_at?->format('j M Y') ?? '',
                        'missing_display' => $view['missing_display'],
                        'record_line' => $view['record_line'],
                        'linked_account' => $lead->converted_user_id !== null
                            ? 'Linked to a therapist account (user ID '.$lead->converted_user_id.')'
                            : '',
                    ],
                ],
            ];
        })
        ->all();

    $filterChips = $this->activeFilterChips();
    $moreFiltersActive = $this->moreFiltersActiveCount();
    $panelFiltersActive = $this->panelFiltersActiveCount();
    $isDescending = $direction === 'desc';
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
                    email: '',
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
            <div
                class="leads-page__filterbar"
                role="search"
                aria-label="Lead filters"
                x-data="{ moreOpen: @js($moreFiltersActive > 0), panelOpen: false }"
                x-bind:class="{ 'leads-page__filterbar--panel-open': panelOpen }"
            >
                <div class="leads-page__filter-main">
                    <div class="leads-page__search">
                        <label class="leads-page__sr-only" for="leads-search">Search leads</label>
                        <x-heroicon-o-magnifying-glass class="leads-page__search-icon" aria-hidden="true" />
                        <input
                            id="leads-search"
                            type="search"
                            class="leads-page__input leads-page__input--search"
                            placeholder="Name, phone, Instagram, email or city"
                            maxlength="120"
                            wire:model.live.debounce.300ms="search"
                        >
                    </div>

                    <button
                        type="button"
                        class="leads-page__toggle leads-page__toggle--panel"
                        x-on:click="panelOpen = ! panelOpen"
                        x-bind:aria-expanded="panelOpen ? 'true' : 'false'"
                        aria-expanded="false"
                        aria-controls="leads-filter-panel"
                    >
                        <x-heroicon-o-funnel class="leads-page__toggle-icon" aria-hidden="true" />
                        <span>Filters{{ $panelFiltersActive > 0 ? ' ('.$panelFiltersActive.')' : '' }}</span>
                    </button>

                    <div class="leads-page__filter-panel" id="leads-filter-panel">
                        <div class="leads-page__filter-primary">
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

                            <button
                                type="button"
                                class="leads-page__toggle leads-page__toggle--more"
                                x-on:click="moreOpen = ! moreOpen"
                                x-bind:aria-expanded="moreOpen ? 'true' : 'false'"
                                aria-expanded="{{ $moreFiltersActive > 0 ? 'true' : 'false' }}"
                                aria-controls="leads-more-filters"
                            >
                                <x-heroicon-o-adjustments-horizontal class="leads-page__toggle-icon" aria-hidden="true" />
                                <span>More filters{{ $moreFiltersActive > 0 ? ' ('.$moreFiltersActive.')' : '' }}</span>
                                <x-heroicon-o-chevron-down class="leads-page__toggle-chevron" aria-hidden="true" />
                            </button>
                        </div>

                        <div
                            id="leads-more-filters"
                            @class(['leads-page__more-filters', 'leads-page__more-filters--open' => $moreFiltersActive > 0])
                            x-bind:class="{ 'leads-page__more-filters--open': moreOpen }"
                        >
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
                        </div>
                    </div>
                </div>

                @if ($filterChips !== [])
                    <ul class="leads-page__chips" aria-label="Active filters">
                        @foreach ($filterChips as $chip)
                            <li>
                                <button
                                    type="button"
                                    class="leads-page__chip"
                                    wire:click="removeFilter('{{ $chip['key'] }}')"
                                    aria-label="Remove filter {{ $chip['label'] }}"
                                >
                                    <span class="leads-page__chip-label">{{ $chip['label'] }}</span>
                                    <x-heroicon-m-x-mark class="leads-page__chip-icon" aria-hidden="true" />
                                </button>
                            </li>
                        @endforeach
                        <li>
                            <button
                                type="button"
                                class="leads-page__chip-clear"
                                wire:click="clearFilters"
                                wire:loading.attr="disabled"
                                wire:target="clearFilters"
                            >Clear all</button>
                        </li>
                    </ul>
                @endif
            </div>

            <div class="leads-page__list-bar">
                <p class="leads-page__summary" aria-live="polite">
                    <strong>{{ number_format($paginator->total()) }}</strong>
                    {{ Str::plural('lead', $paginator->total()) }}
                </p>
                <div class="leads-page__list-controls">
                    <div class="leads-page__control">
                        <label for="leads-sort">Sort by</label>
                        <select id="leads-sort" class="leads-page__select leads-page__select--compact" wire:model.live="sort">
                            @foreach ($this->sortOptions as $value => $label)
                                <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button
                            type="button"
                            class="leads-page__direction"
                            wire:click="toggleSortDirection"
                            @disabled($sort === '')
                            aria-label="{{ $isDescending ? 'Sorted descending. Sort ascending' : 'Sorted ascending. Sort descending' }}"
                            title="{{ $isDescending ? 'Descending' : 'Ascending' }}"
                        >
                            @if ($isDescending)
                                <x-heroicon-o-bars-arrow-down class="leads-page__direction-icon" aria-hidden="true" />
                            @else
                                <x-heroicon-o-bars-arrow-up class="leads-page__direction-icon" aria-hidden="true" />
                            @endif
                        </button>
                    </div>
                    <div class="leads-page__control">
                        <label for="leads-per-page">Per page</label>
                        <select id="leads-per-page" class="leads-page__select leads-page__select--compact" wire:model.live="perPage">
                            @foreach ($this->perPageOptions as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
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
                <div class="leads-page__table-wrap">
                    <x-loading.table-overlay wire:target="search,status,source,type,region,importBatch,contactMethod,overdueOnly,clearFilters,removeFilter,filterByCard,sortBy,sort,toggleSortDirection,goToLeadsPage,perPage,createLead,submitEditLeadFromClient,confirmDeleteLead,bulkDeleteSelected,confirmImport" />
                    <table class="leads-page__table">
                        <caption class="leads-page__sr-only">Therapist leads. Column headers with buttons sort the list.</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="leads-page__col-select">
                                    <label class="leads-page__check" for="leads-select-page">
                                        <input id="leads-select-page" type="checkbox" wire:model.live="selectPage">
                                        <span class="leads-page__sr-only">Select all leads on this page</span>
                                        <span class="leads-page__check-text" aria-hidden="true">Select all</span>
                                    </label>
                                </th>
                                @include('filament.admin.pages.partials.leads-sort-header', ['column' => 'name', 'label' => 'Lead', 'class' => 'leads-page__col-lead'])
                                <th scope="col" class="leads-page__col-contact">Contact</th>
                                <th scope="col" class="leads-page__col-source">Source</th>
                                @include('filament.admin.pages.partials.leads-sort-header', ['column' => 'status', 'label' => 'Status', 'class' => 'leads-page__col-status'])
                                @include('filament.admin.pages.partials.leads-sort-header', ['column' => 'follow_up_date', 'label' => 'Follow-up', 'class' => 'leads-page__col-follow-up'])
                                <th scope="col" class="leads-page__col-actions"><span class="leads-page__sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($paginator as $lead)
                                @php
                                    $leadId = (int) $lead->id;
                                    $view = $leadViews[(string) $leadId];
                                    $rowNumber = (($currentLeadsPage - 1) * $paginator->perPage()) + $loop->index + 1;
                                    $followUpValue = $lead->follow_up_date?->format('Y-m-d') ?? '';
                                    $isSelected = in_array($leadId, $selectedIds, true);
                                    $hasContactLinks = $view['whatsapp_url'] !== '' || $view['instagram_url'] !== '' || $view['email_url'] !== '' || $view['website_url'] !== '';
                                @endphp
                                <tr
                                    wire:key="lead-row-{{ $leadId }}"
                                    @class([
                                        'leads-page__row',
                                        'leads-page__row--overdue' => $view['is_overdue'],
                                        'leads-page__row--selected' => $isSelected,
                                    ])
                                >
                                    <td class="leads-page__col-select">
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
                                    <td class="leads-page__col-lead">
                                        <div class="leads-page__lead-line">
                                            <span class="leads-page__row-number">#{{ number_format($rowNumber) }}</span>
                                            <button
                                                type="button"
                                                class="leads-page__name"
                                                x-on:click="openDetailsById({{ $leadId }})"
                                            >{{ $lead->name }}</button>
                                        </div>
                                        @if ($view['table_meta'] !== '')
                                            <p class="leads-page__lead-meta">{{ $view['table_meta'] }}</p>
                                        @endif
                                        @if (filled($lead->notes))
                                            <p class="leads-page__lead-notes" title="{{ $lead->notes }}">{{ Str::limit($lead->notes, $notesPreviewLength) }}</p>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-contact">
                                        @if ($view['contact_text'] !== '')
                                            <span class="leads-page__contact-text">{{ $view['contact_text'] }}</span>
                                        @endif
                                        @if ($hasContactLinks)
                                            <span class="leads-page__contact-links">
                                                @if ($view['whatsapp_url'] !== '')
                                                    <a
                                                        class="leads-page__contact-link leads-page__contact-link--whatsapp"
                                                        href="{{ $view['whatsapp_url'] }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        title="WhatsApp"
                                                        aria-label="Message {{ $lead->name }} on WhatsApp (opens in a new tab)"
                                                    >
                                                        <x-heroicon-o-chat-bubble-left-right class="leads-page__contact-icon" aria-hidden="true" />
                                                    </a>
                                                @endif
                                                @if ($view['instagram_url'] !== '')
                                                    <a
                                                        class="leads-page__contact-link"
                                                        href="{{ $view['instagram_url'] }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        title="Instagram {{ $view['handle'] }}"
                                                        aria-label="Instagram profile {{ $view['handle'] }} of {{ $lead->name }} (opens in a new tab)"
                                                    >
                                                        <x-heroicon-o-camera class="leads-page__contact-icon" aria-hidden="true" />
                                                    </a>
                                                @endif
                                                @if ($view['email_url'] !== '')
                                                    <a
                                                        class="leads-page__contact-link"
                                                        href="{{ $view['email_url'] }}"
                                                        title="Email {{ $lead->email }}"
                                                        aria-label="Email {{ $lead->name }}"
                                                    >
                                                        <x-heroicon-o-envelope class="leads-page__contact-icon" aria-hidden="true" />
                                                    </a>
                                                @endif
                                                @if ($view['website_url'] !== '')
                                                    <a
                                                        class="leads-page__contact-link"
                                                        href="{{ $view['website_url'] }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        title="Website"
                                                        aria-label="Website of {{ $lead->name }} (opens in a new tab)"
                                                    >
                                                        <x-heroicon-o-globe-alt class="leads-page__contact-icon" aria-hidden="true" />
                                                    </a>
                                                @endif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-source">
                                        @if ($lead->source !== null)
                                            <span class="leads-page__source">{{ $lead->source->label() }}</span>
                                        @endif
                                        @if ($view['source_meta'] !== '')
                                            <span class="leads-page__source-meta">{{ $view['source_meta'] }}</span>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-status">
                                        <label class="leads-page__sr-only" for="lead-status-{{ $leadId }}">Status for {{ $lead->name }}</label>
                                        <select
                                            id="lead-status-{{ $leadId }}"
                                            wire:key="lead-status-{{ $leadId }}-{{ $lead->status->value }}"
                                            @class([
                                                'leads-page__inline-select',
                                                'leads-page__inline-select--'.TherapistLeadStatusBadgeVariant::for($lead->status),
                                            ])
                                            wire:change="updateLeadStatus({{ $leadId }}, $event.target.value)"
                                        >
                                            @foreach ($this->statusOptions as $value => $label)
                                                <option value="{{ $value }}" @selected($lead->status->value === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="leads-page__col-follow-up">
                                        <label class="leads-page__follow-up-label" for="lead-follow-up-{{ $leadId }}">
                                            <span aria-hidden="true">Follow-up</span>
                                            <span class="leads-page__sr-only">Follow-up date for {{ $lead->name }}</span>
                                        </label>
                                        <input
                                            id="lead-follow-up-{{ $leadId }}"
                                            type="date"
                                            wire:key="lead-follow-up-{{ $leadId }}-{{ $followUpValue }}"
                                            @class(['leads-page__inline-date', 'leads-page__inline-date--overdue' => $view['is_overdue']])
                                            value="{{ $followUpValue }}"
                                            wire:change="updateLeadFollowUp({{ $leadId }}, $event.target.value)"
                                        >
                                        @if ($view['is_overdue'])
                                            <span class="leads-page__overdue-tag">Overdue</span>
                                        @endif
                                    </td>
                                    <td class="leads-page__col-actions">
                                        <div class="leads-page__row-actions" role="group" aria-label="Actions for {{ $lead->name }}">
                                            <button
                                                type="button"
                                                class="pcd-icon-btn"
                                                x-on:click="openDetailsById({{ $leadId }})"
                                                aria-label="View details for {{ $lead->name }}"
                                                title="View details"
                                            >
                                                <x-heroicon-o-eye class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--edit"
                                                x-on:click="openEditById({{ $leadId }})"
                                                aria-label="Edit {{ $lead->name }}"
                                                title="Edit"
                                            >
                                                <x-heroicon-o-pencil class="pcd-icon size-4" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                class="pcd-icon-btn pcd-icon-btn--danger"
                                                x-on:click="openDeleteModal({{ $leadId }})"
                                                aria-label="Delete {{ $lead->name }}"
                                                title="Delete"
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
            @include('filament.admin.pages.partials.lead-details-drawer')
            @include('filament.admin.pages.partials.edit-lead-modal')
            @include('filament.admin.pages.partials.delete-lead-confirm')
        </div>
    </div>
</x-filament::page>
