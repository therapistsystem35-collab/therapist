@php
    use App\Domains\Templates\Enums\TemplateFieldType;

    /** @var \App\Domains\Templates\Models\Template|null $template */
    $template = $this->loadedTemplate;
    $fields = $template?->fields ?? collect();
    $isDraft = $this->isDraftPreview();
    $answerableCount = $fields->filter(
        static fn ($field): bool => TemplateFieldType::tryFrom((string) ($field->type ?? ''))?->isAnswerable() ?? false,
    )->count();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}" rel="stylesheet">
    @endpush

    <div
        class="templates-page template-details-page"
        @unless ($isDraft)
            x-data="{
                deleteModalOpen: false,
                deleteSubmitting: false,
                openDeleteModal() {
                    if (this.deleteSubmitting) return;
                    this.deleteModalOpen = true;
                },
                closeDeleteModal() {
                    if (this.deleteSubmitting) return;
                    this.deleteModalOpen = false;
                },
                async confirmDeleteTemplate() {
                    if (this.deleteSubmitting) return;
                    this.deleteSubmitting = true;
                    try {
                        await $wire.deleteTemplate();
                    } finally {
                        this.deleteSubmitting = false;
                    }
                },
            }"
            x-effect="document.body.style.overflow = deleteModalOpen ? 'hidden' : ''"
        @endunless
    >
        <div class="template-details-toolbar">
            <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate class="template-details-toolbar__crumb" />
            <div class="template-details-toolbar__actions">
                @if ($isDraft)
                    <a href="{{ $this->backUrl() }}" class="template-details-secondary-btn" wire:navigate="false">{{ $this->backLabel() }}</a>
                @else
                    @if ($this->canDelete())
                        <button
                            type="button"
                            class="template-details-delete-btn template-details-delete-btn--toolbar"
                            x-on:click="openDeleteModal()"
                        >
                            Delete
                        </button>
                    @endif
                    @if ($this->canEdit())
                        <a href="{{ $this->editUrl() }}" class="template-details-edit-btn" wire:navigate="false">Edit</a>
                    @endif
                @endif
            </div>
        </div>

        @if ($isDraft)
            @include('filament.physio.templates.partials.template-preview-body')
        @else
            <div class="template-details-shell">
                <div class="template-details-main">
                    @include('filament.physio.templates.partials.template-preview-body')
                </div>

                <aside class="template-details-sidebar" aria-label="Template information">
                    <section class="physio-section-card" aria-label="Overview">
                        <div class="template-details-overview-groups">
                            <div class="template-details-overview-group">
                                <p class="template-details-overview-group__title">Details</p>
                                <dl class="template-details-overview-dl">
                                    <div class="template-details-overview-dl__row">
                                        <dt>Owner</dt>
                                        <dd>{{ $this->ownerLabel() }}</dd>
                                    </div>
                                    <div class="template-details-overview-dl__row">
                                        <dt>Applies to</dt>
                                        <dd>{{ $this->appliesToLabel() }}</dd>
                                    </div>
                                    <div class="template-details-overview-dl__row">
                                        <dt>Status</dt>
                                        <dd class="template-details-status-cell">
                                            <span class="template-details-status-badge {{ $this->isActiveForTherapist() ? 'template-details-status-badge--active' : 'template-details-status-badge--inactive' }}">
                                                {{ $this->isActiveForTherapist() ? 'Active' : 'Inactive' }}
                                            </span>
                                            @if ($this->canToggleTemplateActive())
                                                <button type="button" class="template-details-status-toggle" wire:click="toggleTemplateActive">
                                                    {{ $this->isActiveForTherapist() ? 'Deactivate' : 'Activate' }}
                                                </button>
                                            @endif
                                        </dd>
                                    </div>
                                </dl>
                            </div>

                            <div class="template-details-overview-group">
                                <p class="template-details-overview-group__title">Usage</p>
                                <dl class="template-details-overview-dl">
                                    <div class="template-details-overview-dl__row">
                                        <dt>Questions</dt>
                                        <dd>{{ $answerableCount }}</dd>
                                    </div>
                                    <div class="template-details-overview-dl__row">
                                        <dt>Times used</dt>
                                        <dd>{{ $this->caseUsages->count() }}</dd>
                                    </div>
                                    <div class="template-details-overview-dl__row">
                                        <dt>Last updated</dt>
                                        <dd>{{ $template?->updated_at?->format('M j, Y') ?? '—' }}</dd>
                                    </div>
                                </dl>
                            </div>
                        </div>
                    </section>
                </aside>
            </div>

            @if ($this->canDelete())
                <div class="template-details-mobile-footer">
                    <button
                        type="button"
                        class="template-details-delete-btn template-details-delete-btn--mobile"
                        x-on:click="openDeleteModal()"
                    >
                        Delete template
                    </button>
                </div>
            @endif
        @endif

        @unless ($isDraft)
            @if ($this->canDelete())
                <x-confirm-modal
                    title="Delete template?"
                    subtitle="This action cannot be undone."
                    alpine-show="deleteModalOpen"
                    lock-when="deleteSubmitting"
                    dialog-id="physio-delete-template-modal"
                >
                    <p class="tm-confirm-text">Permanently remove this template from your library?</p>
                    <p
                        class="tm-confirm-name tm-confirm-name--block"
                        title="{{ $template?->name ?? 'this template' }}"
                    >{{ $template?->name ?? 'this template' }}</p>
                    <p class="tm-confirm-hint">
                        Deletion is only available when this template has no filled patient entries yet.
                    </p>

                    <x-slot:footer>
                        <button
                            type="button"
                            class="tm-btn tm-btn--cancel"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="closeDeleteModal()"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            class="tm-btn tm-btn--danger"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="confirmDeleteTemplate()"
                        >
                            <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete template" busy-label="Deleting…" />
                        </button>
                    </x-slot:footer>
                </x-confirm-modal>
            @endif
        @endunless
    </div>
</x-filament::page>
