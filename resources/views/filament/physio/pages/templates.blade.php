<x-filament::page>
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
                <a href="{{ $createUrl }}" class="create-template-btn">+ Create template</a>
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
                @endphp

                <article class="template-card template-library-card" role="listitem" wire:key="physio-template-{{ $template['key'] }}">
                    <div class="template-library-body">
                        <div class="{{ $iconClass }}" aria-hidden="true">
                            @if ($iconTone === 'success')
                                <svg viewBox="0 0 24 24">
                                    <path
                                        d="M19 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2Zm-9 14l-4-4l1.41-1.41L10 14.17l6.59-6.59L18 9l-8 8Z"
                                    />
                                </svg>
                            @elseif ($iconTone === 'accent')
                                <svg viewBox="0 0 24 24">
                                    <path
                                        d="M12 3a9 9 0 1 0 9 9a9.01 9.01 0 0 0-9-9Zm1 13h-2v-2h2v2Zm0-4h-2V7h2v5Z"
                                    />
                                </svg>
                            @else
                                <svg viewBox="0 0 24 24">
                                    <path
                                        d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6Zm-1 2l5 5h-4a1 1 0 0 1-1-1V4ZM8 12h8v2H8v-2Zm0 4h8v2H8v-2Z"
                                    />
                                </svg>
                            @endif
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
                            class="secondary-btn"
                            wire:navigate="false"
                        >View</a>
                        <a
                            href="{{ $this->editUrlFor($template['key']) }}"
                            class="secondary-btn"
                            wire:navigate="false"
                        >Edit</a>
                        <a
                            href="{{ $this->previewUrlFor($template['key']) }}"
                            class="secondary-btn"
                            wire:navigate="false"
                        >Preview</a>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</x-filament::page>
