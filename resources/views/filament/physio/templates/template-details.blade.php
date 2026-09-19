@php
    use App\Domains\Templates\Enums\TemplateFieldType;

    /** @var \App\Domains\Templates\Models\Template|null $template */
    $template = $this->loadedTemplate;
    $fields = $template?->fields ?? collect();
    $answerableCount = $fields->filter(
        static fn ($field): bool => TemplateFieldType::tryFrom((string) ($field->type ?? ''))?->isAnswerable() ?? false,
    )->count();
@endphp

<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')

    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/templates.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/template-details.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/template-fillout.css')) }}" rel="stylesheet">
    @endpush

    <div
        class="templates-page template-builder-page template-details-page template-details-page--forms"
        x-data="{
            deleteModalOpen: false,
            deleteSubmitting: false,
            settingsOpen: false,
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
        x-effect="window.theralinkBodyScrollLock?.syncOwner('template-details', deleteModalOpen)"
    >
        <div class="template-builder-toolbar tpl-forms-header">
            <div class="template-builder-toolbar__lead">
                <a
                    href="{{ \App\Filament\Physio\Pages\TemplatesList::getUrl(panel: 'physio') }}"
                    class="template-builder-back"
                    wire:navigate
                >
                    <x-heroicon-o-arrow-left class="template-builder-back__icon" aria-hidden="true" />
                    <span>Back to templates</span>
                </a>
            </div>
            <div class="template-builder-toolbar__actions tpl-forms-header__actions">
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
            </div>
        </div>

        @include('filament.physio.templates.partials.template-preview-body')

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
    </div>
</x-filament::page>
