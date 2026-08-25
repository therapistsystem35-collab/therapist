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
                <article
                    class="template-card template-library-card{{ $this->isActiveForTherapist($template) ? '' : ' template-library-card--inactive' }}"
                    role="listitem"
                    wire:key="physio-template-{{ $template->id }}"
                    x-show="matches(@js($template->name), @js($template->desc ?? ''))"
                    x-cloak
                >
                    @php $questionCount = $this->templateQuestionCount($template); @endphp
                    <div class="template-library-body">
                        <div class="template-icon{{ $this->isActiveForTherapist($template) ? '' : ' template-icon--muted' }}" aria-hidden="true">
                            <x-dynamic-component :component="$this->templateIcon($template)" class="template-icon__svg" />
                        </div>
                        <div class="template-card-main">
                            <div class="template-card-header-row">
                                <div class="template-card-toplabels">
                                    @foreach ($this->templateCategoryBadges($template) as $badge)
                                        <span class="template-category-chip template-category-chip--{{ $badge['variant'] }}">{{ $badge['label'] }}</span>
                                    @endforeach
                                    <span class="template-ownership-caption">{{ $this->templateOwnerLabel($template) }}</span>
                                </div>
                                <span class="template-status-pill template-status-pill--{{ $this->templateStatusVariant($template) }}">
                                    {{ $this->templateStatusLabel($template) }}
                                </span>
                            </div>
                            <h2 class="template-title">{{ $template->name }}</h2>
                            <p class="template-description">{{ $template->desc ?? 'No description provided.' }}</p>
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
                        <a
                            href="{{ $this->detailsUrlFor($template) }}"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                            wire:navigate="false"
                        >
                            <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">View</span>
                        </a>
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
                            href="{{ $this->previewUrlFor($template) }}"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                            wire:navigate="false"
                        >
                            <x-physio.icon name="document" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Preview</span>
                        </a>
                        <button
                            type="button"
                            @class([
                                'pcd-btn',
                                'pcd-btn--secondary',
                                'pcd-btn--section-edit',
                                'pcd-btn--compact',
                                'pcd-btn--secondary-red' => $this->contextualActionLabel($template) === 'Delete',
                            ])
                            wire:click="confirmTemplateAction({{ $template->id }})"
                            @disabled($this->contextualActionDisabled($template))
                            @if ($this->contextualActionDisabled($template))
                                title="{{ $this->contextualActionDisabledReason($template) }}"
                            @endif
                        >
                            <span class="pcd-btn__label">{{ $this->contextualActionLabel($template) }}</span>
                        </button>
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

        @if ($showActionModal)
            <template x-teleport="body">
                <div
                    class="template-action-modal-backdrop"
                    wire:click.self="closeActionModal"
                >
                    <div @class([
                        'template-action-modal',
                        'template-action-modal--danger' => $this->contextualActionIsDelete(),
                    ])>
                        <h2 class="template-action-modal__title">{{ $this->contextualActionHeading() }}</h2>
                        <p class="template-action-modal__body">{{ $this->contextualActionBody() }}</p>
                        <div class="template-action-modal__actions">
                            <button
                                type="button"
                                wire:click="closeActionModal"
                                class="template-action-modal__btn template-action-modal__btn--cancel"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                wire:click="performTemplateAction"
                                @class([
                                    'template-action-modal__btn',
                                    'template-action-modal__btn--confirm',
                                    'template-action-modal__btn--danger' => $this->contextualActionIsDelete(),
                                ])
                            >
                                {{ $this->contextualActionConfirmLabel() }}
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        @endif
    </div>
</x-filament::page>
