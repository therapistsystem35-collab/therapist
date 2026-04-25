<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">

    <div
        class="patients-page page-container"
        data-folder-base-url="{{ \App\Filament\Physio\Patients\Pages\PatientFolder::getUrl(panel: 'physio') }}"
        data-patient-id="{{ $patientId }}"
        data-folders='@json($folders)'
        x-data="physioProfilePage($el)"
    >
        <div class="patient-summary-card">
            <div class="patient-summary-header">
                <div class="patient-identity">
                    <div class="patient-avatar-lg">JA</div>
                    <div>
                        <p class="page-eyebrow">Patient Profile</p>
                        <h2 class="patient-name">{{ $patientName }}</h2>
                        <p class="patient-basic-line">34 years • Male • +961 71 123 456</p>
                        <p class="patient-id-line">
                            File No: <span>P-000123</span> •
                            Physio Code: <span>PHY-09</span>
                        </p>
                    </div>
                </div>
                <div class="patient-summary-actions">
                    <button class="add-btn" type="button">+ New Case</button>
                    <button class="secondary-btn" type="button">Edit Patient</button>
                    <button class="danger-btn" type="button">Delete Patient</button>
                </div>
            </div>

            <div class="patient-activity-grid">
                <div class="activity-card">
                    <span class="label">Last session</span>
                    <span class="value">Mar 10, 2026</span>
                    <span class="meta">Manual therapy and mobility review</span>
                </div>
                <div class="activity-card">
                    <span class="label">Next appointment</span>
                    <span class="value">Mar 18, 2026</span>
                    <span class="meta">2:00 PM follow-up session</span>
                </div>
                <div class="activity-card quick-actions-card">
                    <span class="label">Quick actions</span>
                    <div class="quick-actions">
                        <button class="secondary-btn" type="button">Add Note</button>
                        <button class="secondary-btn" type="button">Upload File</button>
                        <button class="secondary-btn" type="button">Schedule Appointment</button>
                    </div>
                </div>
            </div>

            <div class="patient-info-sections">
                <div class="info-section-card">
                    <div class="panel-header-row">
                        <h3>Personal Info</h3>
                    </div>
                    <div class="patient-summary-grid profile-grid">
                        <div class="summary-item">
                            <span class="label">DOB</span>
                            <span class="value">1990-06-10</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Gender</span>
                            <span class="value">Male</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Nationality</span>
                            <span class="value">Lebanese</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Profession</span>
                            <span class="value">Engineer</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Education</span>
                            <span class="value">Bachelor</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Marital Status</span>
                            <span class="value">Married</span>
                        </div>
                    </div>
                </div>

                <div class="info-section-card">
                    <div class="panel-header-row">
                        <h3>Contact Info</h3>
                    </div>
                    <div class="patient-summary-grid profile-grid">
                        <div class="summary-item">
                            <span class="label">Phone</span>
                            <span class="value">+961 71 123 456</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Address</span>
                            <span class="value">Beirut, Lebanon</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Father Name</span>
                            <span class="value">Anderson Sr.</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Mother Name</span>
                            <span class="value">Sarah Anderson</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Children</span>
                            <span class="value">2</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Referred By</span>
                            <span class="value">Dr. X</span>
                        </div>
                    </div>
                </div>

                <div class="info-section-card">
                    <div class="panel-header-row">
                        <h3>Medical Info</h3>
                    </div>
                    <div class="patient-summary-grid profile-grid">
                        <div class="summary-item">
                            <span class="label">First Visit</span>
                            <span class="value">2026-02-20</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Primary Concern</span>
                            <span class="value">Lower back pain</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Allergies</span>
                            <span class="value">None reported</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Current Plan</span>
                            <span class="value">8-session mobility program</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Risk Level</span>
                            <span class="value">Low</span>
                        </div>
                        <div class="summary-item">
                            <span class="label">Physician</span>
                            <span class="value">Dr. X</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="folder-header-row page-header">
            <div>
                <p class="page-eyebrow">Patient Records</p>
                <h2 class="section-title">Folders</h2>
                <p class="page-subtitle">Open notes and file folders by category.</p>
            </div>

            <div class="page-actions">
                <button
                    class="secondary-btn"
                    type="button"
                    x-on:click="openCreateFolderModal()"
                >
                    New Folder
                </button>
            </div>
        </div>

        <div class="folder-grid">
            <template x-for="folder in folders" :key="folder.id">
                <a
                    class="folder-item folder-card-link"
                    :href="folderUrl(folder)"
                >
                    <div class="folder-icon">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="#2563eb" aria-hidden="true">
                            <path d="M10 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-8l-2-2z"/>
                        </svg>
                    </div>
                    <div class="folder-copy">
                        <div class="folder-name" x-text="folderTitle(folder)"></div>
                        <div class="folder-count" x-text="folderCountLabel(folder)"></div>
                        <div class="folder-description" x-text="folderDescription(folder.type)"></div>
                    </div>
                </a>
            </template>
        </div>

        <div
            class="modal-backdrop"
            x-cloak
            x-show="showCreateFolderModal"
            x-transition.opacity
            x-on:click.self="closeCreateFolderModal()"
            x-on:keydown.escape.window="closeCreateFolderModal()"
        >
            <div class="modal-panel" x-show="showCreateFolderModal" x-transition.scale.origin.top>
                <div class="modal-header">
                    <div>
                        <p class="page-eyebrow">New Folder</p>
                        <h3>Create Folder</h3>
                        <p class="page-subtitle">Add a notes or files folder for this patient.</p>
                    </div>
                </div>

                <form class="folder-form" x-on:submit.prevent="createFolder()">
                    <div class="field-group">
                        <label class="field-label" for="folder-name">Folder Name</label>
                        <input
                            id="folder-name"
                            type="text"
                            class="field-input"
                            placeholder="Enter folder name"
                            x-model="folderName"
                        >
                        <p class="field-error" x-show="folderError" x-text="folderError"></p>
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="folder-type">Folder Type</label>
                        <select id="folder-type" class="field-input" x-model="folderType">
                            <option value="notes">notes</option>
                            <option value="files">files</option>
                        </select>
                    </div>

                    <div class="modal-actions">
                        <button
                            class="secondary-btn"
                            type="button"
                            x-on:click="closeCreateFolderModal()"
                        >
                            Cancel
                        </button>
                        <button class="primary-btn" type="submit">Create Folder</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="{{ asset('js/filament/filament/profile.js') }}"></script>
</x-filament::page>

