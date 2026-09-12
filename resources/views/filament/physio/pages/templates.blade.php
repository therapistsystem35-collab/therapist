<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
    @endpush

    @php
        $createUrl = \App\Filament\Physio\Templates\EditTemplate::getUrl(panel: 'physio');
        $templates = $this->templates;
        $searchCatalog = $templates
            ->map(static fn (\App\Domains\Templates\Models\Template $template): array => [
                'id' => (int) $template->id,
                'name' => (string) $template->name,
                'description' => (string) ($template->desc ?? ''),
            ])
            ->values()
            ->all();
    @endphp

    <div
        class="templates-page"
        x-data="{
            search: '',
            catalog: @js($searchCatalog),
            templateActionSubmitting: false,
            matches(name, description) {
                const query = this.search.trim().toLowerCase();
                if (query === '') {
                    return true;
                }

                return String(name).toLowerCase().includes(query)
                    || String(description).toLowerCase().includes(query);
            },
            get visibleCount() {
                return this.catalog.filter((template) => this.matches(template.name, template.description)).length;
            },
            closeTemplateActionModal() {
                if (this.templateActionSubmitting) return;
                $wire.closeActionModal();
            },
            submitTemplateAction() {
                if (this.templateActionSubmitting) return;
                this.templateActionSubmitting = true;
                $wire.performTemplateAction().finally(() => { this.templateActionSubmitting = false; });
            },
        }"
    >
        <header class="templates-page__header">
            <div>
                <h1 class="templates-page__title">Templates</h1>
                <p class="templates-page__subtitle">Build reusable patient intake and assessment forms.</p>
            </div>
        </header>

        <div class="templates-toolbar">
            <div class="templates-search">
                <x-heroicon-o-magnifying-glass class="templates-search__icon" aria-hidden="true" />
                <input
                    type="search"
                    name="templates_search"
                    placeholder="Search templates…"
                    autocomplete="off"
                    aria-label="Search templates"
                    x-model="search"
                />
            </div>
            <div class="templates-actions">
                <a href="{{ $createUrl }}" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                    <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Create template</span>
                </a>
            </div>
        </div>

        <div class="templates-list" role="list">
            @forelse ($templates as $template)
                @php
                    $isActive = $this->isActiveForTherapist($template);
                    $cardActionLabel = $this->contextualActionLabel($template);
                @endphp
                <article
                    class="template-card template-library-card{{ $isActive ? '' : ' template-library-card--inactive' }}"
                    role="listitem"
                    wire:key="physio-template-{{ $template->id }}"
                    x-show="matches(@js($template->name), @js($template->desc ?? ''))"
                    x-cloak
                >
                    @php
                        $questionCount = $this->templateQuestionCount($template);
                    @endphp
                    <button
                        type="button"
                        @class([
                            'template-card-icon-btn',
                            'template-card-icon-btn--corner',
                            'template-card-icon-btn--danger' => $cardActionLabel === 'Delete',
                        ])
                        wire:click="confirmTemplateAction({{ $template->id }})"
                        title="{{ $cardActionLabel }}"
                        aria-label="{{ $cardActionLabel }}"
                    >
                        @if ($cardActionLabel === 'Delete')
                            <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        @elseif ($cardActionLabel === 'Activate')
                            <x-physio.icon name="arrow-path" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        @else
                            <x-physio.icon name="archive-box" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        @endif
                    </button>
                    <div class="template-library-body">
                        <div class="template-icon{{ $isActive ? '' : ' template-icon--muted' }}" aria-hidden="true">
                            <x-dynamic-component :component="$this->templateIcon($template)" class="template-icon__svg" />
                        </div>
                        <div class="template-card-main">
                            <h2 class="template-title" title="{{ $template->name }}">{{ $template->name }}</h2>
                            <p class="template-description" title="{{ $template->desc ?? 'No description provided.' }}">{{ $template->desc ?? 'No description provided.' }}</p>
                            <div class="template-stats-row" aria-label="Template stats">
                                <span class="template-stat {{ $questionCount === 0 ? 'template-stat--empty' : '' }}">
                                    @if ($questionCount === 0)
                                        <x-heroicon-o-exclamation-triangle class="template-stat__icon" aria-hidden="true" />
                                        No questions added yet
                                    @else
                                        {{ $questionCount }} questions
                                    @endif
                                </span>
                                <span class="template-stat">Updated {{ optional($template->updated_at)->format('M j, Y') ?? '—' }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="template-card-actions template-library-actions">
                        @if ($this->canEditTemplate($template))
                            <a
                                href="{{ $this->editUrlFor($template) }}"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                                wire:navigate="false"
                            >
                                <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Edit</span>
                            </a>
                        @else
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                                disabled
                                title="{{ $this->editDisabledReason($template) }}"
                            >
                                <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Edit</span>
                            </button>
                        @endif
                        <a
                            href="{{ $this->detailsUrlFor($template) }}"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                            wire:navigate="false"
                        >
                            <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">View</span>
                        </a>
                    </div>
                    <div
                        class="template-card-menu action-menu"
                        x-data="{ menuOpen: false }"
                        x-bind:class="{ 'open': menuOpen }"
                        x-on:click.outside="menuOpen = false"
                    >
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit template-card-menu__trigger"
                            x-on:click="menuOpen = !menuOpen"
                            x-bind:aria-expanded="menuOpen"
                            aria-haspopup="menu"
                        >
                            <x-heroicon-o-ellipsis-horizontal class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">More actions</span>
                        </button>
                        <div class="menu-dropdown template-card-menu__dropdown" role="menu" x-cloak x-show="menuOpen">
                            <button
                                type="button"
                                class="menu-item template-card-menu__item"
                                role="menuitem"
                                @class(['danger-link' => $cardActionLabel === 'Delete'])
                                wire:click="confirmTemplateAction({{ $template->id }})"
                                x-on:click="menuOpen = false"
                            >
                                {{ $cardActionLabel }}
                            </button>
                        </div>
                    </div>
                </article>
            @empty
                <div class="templates-empty">
                    <div class="templates-empty__icon" aria-hidden="true">
                        <x-heroicon-o-document-text class="size-8" />
                    </div>
                    <h3 class="templates-empty__title">No templates yet</h3>
                    <p class="templates-empty__subtitle">Create a reusable intake or assessment form to get started.</p>
                </div>
            @endforelse

            @if ($templates->isNotEmpty())
                <div
                    class="templates-empty"
                    x-show="search.trim() !== '' && visibleCount === 0"
                    x-cloak
                >
                    <div class="templates-empty__icon" aria-hidden="true">
                        <x-heroicon-o-magnifying-glass class="size-8" />
                    </div>
                    <h3 class="templates-empty__title">No templates match your search</h3>
                    <p class="templates-empty__subtitle">Try a different name or clear the search field.</p>
                </div>
            @endif
        </div>

        <x-confirm-modal
            :title="$this->contextualActionHeading()"
            alpine-show="$wire.showActionModal"
            alpine-close-method="closeTemplateActionModal()"
            lock-when="templateActionSubmitting"
            dialog-id="template-action"
            :variant="$this->contextualActionIsDelete() ? 'alert' : 'confirm'"
        >
            @if ($this->contextualActionSubjectName() !== null)
                <p class="tm-confirm-text" style="margin:0 0 0.5rem;font-weight:600;" title="{{ $this->contextualActionSubjectName() }}">
                    {{ $this->contextualActionSubjectName() }}
                </p>
            @endif
            <p class="tm-confirm-text">{{ $this->contextualActionBody() }}</p>
            <x-slot name="footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="templateActionSubmitting"
                    x-on:click="closeTemplateActionModal()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    x-bind:disabled="templateActionSubmitting"
                    x-on:click="submitTemplateAction()"
                    @class([
                        'tm-btn',
                        $this->contextualActionIsDelete() ? 'tm-btn--danger' : 'tm-btn--primary',
                    ])
                >
                    <x-loading.busy-button
                        alpine-busy="templateActionSubmitting"
                        :idle-label="$this->contextualActionConfirmLabel()"
                        busy-label="Processing…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>
    </div>
</x-filament::page>
