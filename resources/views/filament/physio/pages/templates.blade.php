<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">

    @php
        $createUrl = \App\Filament\Physio\Templates\EditTemplate::getUrl(panel: 'physio');
        $detailsUrl = \App\Filament\Physio\Templates\TemplateDetails::getUrl(panel: 'physio');
        $previewUrl = \App\Filament\Physio\Templates\PreviewTemplate::getUrl(panel: 'physio');
    @endphp

    <div class="templates-page">
        <p class="templates-eyebrow">Library</p>

        <div class="templates-header">
            <div>
                <h1 class="templates-library-title">Template library</h1>
                <p>Build reusable patient intake and assessment forms.</p>
            </div>
            <div class="templates-actions">
                <a href="{{ $createUrl }}" class="create-template-btn">+ Create template</a>
            </div>
        </div>

        <div class="templates-toolbar">
            <div class="templates-search">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path
                        d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z"
                    />
                </svg>
                <input type="search" name="templates_search" placeholder="Search templates…" autocomplete="off" />
            </div>
        </div>

        <div class="templates-list" role="list">
            <article class="template-card template-library-card" role="listitem">
                <div class="template-library-body">
                    <div class="template-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path
                                d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6Zm-1 2l5 5h-4a1 1 0 0 1-1-1V4ZM8 12h8v2H8v-2Zm0 4h8v2H8v-2Z"
                            />
                        </svg>
                    </div>
                    <div class="template-card-main">
                        <h2 class="template-title">Patient intake</h2>
                        <p class="template-description">
                            Collect demographics, chief complaint, and medical history before the first visit.
                        </p>
                        <div class="template-meta" aria-label="Template stats">
                            <span>8 questions</span>
                            <span>Updated Mar 2</span>
                        </div>
                    </div>
                </div>
                <div class="template-card-actions template-library-actions">
                    <a href="{{ $detailsUrl }}" class="secondary-btn">View</a>
                    <a href="{{ $createUrl }}" class="secondary-btn">Edit</a>
                    <a href="{{ $previewUrl }}" class="secondary-btn">Preview</a>
                </div>
            </article>

            <article class="template-card template-library-card" role="listitem">
                <div class="template-library-body">
                    <div class="template-icon success" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path
                                d="M19 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2Zm-9 14l-4-4l1.41-1.41L10 14.17l6.59-6.59L18 9l-8 8Z"
                            />
                        </svg>
                    </div>
                    <div class="template-card-main">
                        <h2 class="template-title">Pain assessment (VAS)</h2>
                        <p class="template-description">
                            Numeric pain scale plus aggravating and relieving factors for follow-ups.
                        </p>
                        <div class="template-meta" aria-label="Template stats">
                            <span>5 questions</span>
                            <span>Updated Feb 18</span>
                        </div>
                    </div>
                </div>
                <div class="template-card-actions template-library-actions">
                    <a href="{{ $detailsUrl }}" class="secondary-btn">View</a>
                    <a href="{{ $createUrl }}" class="secondary-btn">Edit</a>
                    <a href="{{ $previewUrl }}" class="secondary-btn">Preview</a>
                </div>
            </article>

            <article class="template-card template-library-card" role="listitem">
                <div class="template-library-body">
                    <div class="template-icon accent" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path
                                d="M12 3a9 9 0 1 0 9 9a9.01 9.01 0 0 0-9-9Zm1 13h-2v-2h2v2Zm0-4h-2V7h2v5Z"
                            />
                        </svg>
                    </div>
                    <div class="template-card-main">
                        <h2 class="template-title">Discharge summary</h2>
                        <p class="template-description">
                            Structured wrap-up with goals met, home program, and next steps.
                        </p>
                        <div class="template-meta" aria-label="Template stats">
                            <span>6 questions</span>
                            <span>Updated Jan 7</span>
                        </div>
                    </div>
                </div>
                <div class="template-card-actions template-library-actions">
                    <a href="{{ $detailsUrl }}" class="secondary-btn">View</a>
                    <a href="{{ $createUrl }}" class="secondary-btn">Edit</a>
                    <a href="{{ $previewUrl }}" class="secondary-btn">Preview</a>
                </div>
            </article>
        </div>
    </div>
</x-filament::page>
