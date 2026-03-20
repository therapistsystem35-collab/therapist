<x-filament::page>
    <link href="{{ asset('css/filament/Pages/templates.css') }}" rel="stylesheet">

    <div class="templates-page">
        <div class="templates-header">
            <div>
                <h1 class="templates-library-title">Template Library</h1>
                <p>Manage reusable assessment templates for your clinic workflow.</p>
            </div>
            <div class="templates-actions">
                <button
                    type="button"
                    class="create-template-btn"
                    data-nav-url="{{ url('/physio-dashboard/templates/create') }}"
                >
                    Create Template
                </button>
            </div>
        </div>

        <div class="templates-toolbar">
            <div class="templates-search">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <input type="search" id="template-search" placeholder="Search templates by name or description">
            </div>
        </div>

        <div class="templates-list">
            <div class="template-card template-library-card" data-search="Patient Intake Form Collect basic patient details medical history and current concerns.">
                <div class="template-library-body">
                    <div class="template-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M8 4h8l4 4v10a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Zm8 0v4h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <div class="template-card-main">
                        <h2 class="template-title">Patient Intake Form</h2>
                        <p class="template-description">
                            Collect basic patient details, medical history, and current concerns.
                        </p>
                        <div class="template-meta">
                            <span>12 questions</span>
                            <span>Used in 24 responses</span>
                        </div>
                    </div>
                </div>
                <div class="template-card-actions template-library-actions">
                    <button type="button" class="create-template-btn small" data-nav-url="{{ url('/physio-dashboard/templates/preview') }}">
                        Preview
                    </button>
                    <div class="action-menu">
                        <button type="button" class="secondary-btn menu-toggle" aria-expanded="false">More</button>
                        <div class="menu-dropdown">
                            <button type="button" class="menu-item" data-nav-url="{{ url('/physio-dashboard/templates/details') }}">Edit</button>
                            <button type="button" class="menu-item danger-link">Delete</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="template-card template-library-card" data-search="Pain Assessment Focused template for tracking pain location intensity and triggers.">
                <div class="template-library-body">
                    <div class="template-icon success">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 21c4.97-4.07 8-7.46 8-10.86A4.64 4.64 0 0 0 15.36 5 5.04 5.04 0 0 0 12 6.81 5.04 5.04 0 0 0 8.64 5 4.64 4.64 0 0 0 4 10.14C4 13.54 7.03 16.93 12 21Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <div class="template-card-main">
                        <h2 class="template-title">Pain Assessment</h2>
                        <p class="template-description">
                            Focused template for tracking pain location, intensity, and triggers.
                        </p>
                        <div class="template-meta">
                            <span>8 questions</span>
                            <span>Used in 10 responses</span>
                        </div>
                    </div>
                </div>
                <div class="template-card-actions template-library-actions">
                    <button type="button" class="create-template-btn small" data-nav-url="{{ url('/physio-dashboard/templates/preview') }}">
                        Preview
                    </button>
                    <div class="action-menu">
                        <button type="button" class="secondary-btn menu-toggle" aria-expanded="false">More</button>
                        <div class="menu-dropdown">
                            <button type="button" class="menu-item" data-nav-url="{{ url('/physio-dashboard/templates/details') }}">Edit</button>
                            <button type="button" class="menu-item danger-link">Delete</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="template-card template-library-card" data-search="Post-Surgery Follow-Up Capture recovery progress mobility and post-surgery symptoms.">
                <div class="template-library-body">
                    <div class="template-icon accent">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M7 21h10M12 17v4M8 3h8l1 8a5 5 0 1 1-10 0l1-8Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <div class="template-card-main">
                        <h2 class="template-title">Post-Surgery Follow-Up</h2>
                        <p class="template-description">
                            Capture recovery progress, mobility, and post-surgery symptoms.
                        </p>
                        <div class="template-meta">
                            <span>10 questions</span>
                            <span>Used in 6 responses</span>
                        </div>
                    </div>
                </div>
                <div class="template-card-actions template-library-actions">
                    <button type="button" class="create-template-btn small" data-nav-url="{{ url('/physio-dashboard/templates/preview') }}">
                        Preview
                    </button>
                    <div class="action-menu">
                        <button type="button" class="secondary-btn menu-toggle" aria-expanded="false">More</button>
                        <div class="menu-dropdown">
                            <button type="button" class="menu-item" data-nav-url="{{ url('/physio-dashboard/templates/details') }}">Edit</button>
                            <button type="button" class="menu-item danger-link">Delete</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="templates-empty-state" class="templates-empty-state" hidden>
            <div class="empty-state-icon">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M8 4h8l4 4v10a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Zm8 0v4h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
            <h3>No templates found</h3>
            <p>Try a different search, or create a new template to get started.</p>
        </div>
    </div>

    <script src="{{ asset('js/filament/filament/templates.js') }}"></script>
</x-filament::page>

