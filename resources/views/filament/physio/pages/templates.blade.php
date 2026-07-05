<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">

    @php
        $createUrl = \App\Filament\Physio\Templates\EditTemplate::getUrl(panel: 'physio');
    @endphp

    <div class="templates-page">
        <header class="templates-page__header">
            <div>
                <h1 class="templates-page__title">Templates</h1>
                <p class="templates-page__subtitle">Build reusable patient intake and assessment forms.</p>
            </div>
        </header>

        <div class="templates-toolbar">
            <div class="templates-search">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path
                        d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z"
                    />
                </svg>
                <input type="search" name="templates_search" placeholder="Search templates…" autocomplete="off" />
            </div>
            <div class="templates-actions">
                <a href="{{ $createUrl }}" class="pcd-btn pcd-btn--primary pcd-btn--section-edit">
                    <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">Create template</span>
                </a>
            </div>
        </div>

        <div class="templates-list" role="list">
            @foreach ($this->getDummyTemplates() as $template)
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

                <article class="template-card template-library-card" role="listitem" wire:key="physio-template-{{ $template['key'] }}">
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
            @endforeach
        </div>
    </div>
</x-filament::page>
