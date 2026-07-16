<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
    @endpush

    @php
        $createUrl = \App\Filament\Physio\Templates\EditTemplate::getUrl(panel: 'physio');
        $templates = $this->getDummyTemplates();
        $searchCatalog = collect($templates)
            ->map(static fn (array $template): array => [
                'key' => $template['key'],
                'name' => $template['name'],
                'description' => $template['description'],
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
                @php
                    $iconTone = (string) ($template['icon_tone'] ?? 'primary');
                    $iconClass = 'template-icon';

                    if ($iconTone === 'success') {
                        $iconClass .= ' success';
                    } elseif ($iconTone === 'accent') {
                        $iconClass .= ' accent';
                    }

                    $iconComponent = match ((string) ($template['icon'] ?? '')) {
                        'clipboard-document-list' => 'heroicon-o-clipboard-document-list',
                        'chart-bar' => 'heroicon-o-chart-bar',
                        'document-check' => 'heroicon-o-document-check',
                        default => 'heroicon-o-document-text',
                    };
                @endphp

                <article
                    class="template-card template-library-card"
                    role="listitem"
                    wire:key="physio-template-{{ $template['key'] }}"
                    x-show="matches(@js($template['name']), @js($template['description']))"
                    x-cloak
                >
                    <div class="template-library-body">
                        <div class="{{ $iconClass }}" aria-hidden="true">
                            <x-dynamic-component :component="$iconComponent" class="template-icon__svg" />
                        </div>
                        <div class="template-card-main">
                            <h2 class="template-title">{{ $template['name'] }}</h2>
                            <p class="template-description">{{ $template['description'] }}</p>
                            <div class="template-meta" aria-label="Template stats">
                                <span>{{ (int) $template['question_count'] }} questions</span>
                                <span>Updated {{ $template['updated_label'] }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="template-card-actions template-library-actions">
                        <a
                            href="{{ $this->detailsUrlFor($template['key']) }}"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                            wire:navigate="false"
                        >
                            <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">View</span>
                        </a>
                        <a
                            href="{{ $this->editUrlFor($template['key']) }}"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                            wire:navigate="false"
                        >
                            <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Edit</span>
                        </a>
                        <a
                            href="{{ $this->previewUrlFor($template['key']) }}"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                            wire:navigate="false"
                        >
                            <x-physio.icon name="document" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Preview</span>
                        </a>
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

            @if ($templates !== [])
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
    </div>
</x-filament::page>
