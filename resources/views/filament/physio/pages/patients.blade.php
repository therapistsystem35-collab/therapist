<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">

    <div class="patients-page">
        <div class="patients-header">
            <div>
                <p class="patients-eyebrow">Patients</p>
                <h2 class="patients-title">Patient Directory</h2>
                <p class="patients-subtitle">Search, filter, and access patient records quickly.</p>
            </div>
            <button class="add-btn" id="open-create-patient-btn">+ Add Patient</button>
        </div>

        <div class="patients-toolbar">
            <div class="patients-search">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <input type="search" id="patient-search" placeholder="Search by name, phone, or age">
            </div>
            <div class="patients-filter">
                <label for="patient-status-filter">Status</label>
                <select id="patient-status-filter">
                    <option value="all">All statuses</option>
                    <option value="active">Active</option>
                    <option value="recovery">Recovery</option>
                    <option value="new">New</option>
                </select>
            </div>
        </div>

        <div class="patients-table-card">
            <table class="patients-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Age</th>
                        <th>Status</th>
                        <th>Last Visit</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="patient-row" tabindex="0" data-profile-url="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(panel: 'physio') }}" data-status="active" data-search="John Anderson +961 71 123 456 34 Active Mar 10">
                        <td>
                            <div class="patient-cell">
                                <div class="patient-avatar">JA</div>
                                <div class="patient-meta">
                                    <span class="patient-row-name">John Anderson</span>
                                    <span class="patient-row-subtitle">Returning patient</span>
                                </div>
                            </div>
                        </td>
                        <td>+961 71 123 456</td>
                        <td>34</td>
                        <td>
                            <span class="status status-active">
                                <span class="status-icon">●</span>
                                Active
                            </span>
                        </td>
                        <td>Mar 10</td>
                        <td class="actions">
                            <button
                                type="button"
                                class="view-btn row-action"
                                data-nav-url="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(panel: 'physio') }}"
                            >
                                View
                            </button>
                            <div class="row-menu">
                                <button type="button" class="menu-toggle row-action" aria-expanded="false">More</button>
                                <div class="menu-dropdown">
                                    <button type="button" class="menu-item edit-btn row-action">Edit</button>
                                    <button type="button" class="menu-item delete-btn row-action">Delete</button>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <tr class="patient-row" tabindex="0" data-profile-url="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(panel: 'physio') }}" data-status="recovery" data-search="Sarah Ahmed +961 76 987 654 29 Recovery Mar 8">
                        <td>
                            <div class="patient-cell">
                                <div class="patient-avatar secondary">SA</div>
                                <div class="patient-meta">
                                    <span class="patient-row-name">Sarah Ahmed</span>
                                    <span class="patient-row-subtitle">Post-treatment follow-up</span>
                                </div>
                            </div>
                        </td>
                        <td>+961 76 987 654</td>
                        <td>29</td>
                        <td>
                            <span class="status status-recovery">
                                <span class="status-icon">●</span>
                                Recovery
                            </span>
                        </td>
                        <td>Mar 8</td>
                        <td class="actions">
                            <button
                                type="button"
                                class="view-btn row-action"
                                data-nav-url="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(panel: 'physio') }}"
                            >
                                View
                            </button>
                            <div class="row-menu">
                                <button type="button" class="menu-toggle row-action" aria-expanded="false">More</button>
                                <div class="menu-dropdown">
                                    <button type="button" class="menu-item edit-btn row-action">Edit</button>
                                    <button type="button" class="menu-item delete-btn row-action">Delete</button>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <tr class="patient-row" tabindex="0" data-profile-url="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(panel: 'physio') }}" data-status="new" data-search="Michael Smith +961 70 555 111 42 New Mar 5">
                        <td>
                            <div class="patient-cell">
                                <div class="patient-avatar accent">MS</div>
                                <div class="patient-meta">
                                    <span class="patient-row-name">Michael Smith</span>
                                    <span class="patient-row-subtitle">Initial assessment completed</span>
                                </div>
                            </div>
                        </td>
                        <td>+961 70 555 111</td>
                        <td>42</td>
                        <td>
                            <span class="status status-new">
                                <span class="status-icon">●</span>
                                New
                            </span>
                        </td>
                        <td>Mar 5</td>
                        <td class="actions">
                            <button
                                type="button"
                                class="view-btn row-action"
                                data-nav-url="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(panel: 'physio') }}"
                            >
                                View
                            </button>
                            <div class="row-menu">
                                <button type="button" class="menu-toggle row-action" aria-expanded="false">More</button>
                                <div class="menu-dropdown">
                                    <button type="button" class="menu-item edit-btn row-action">Edit</button>
                                    <button type="button" class="menu-item delete-btn row-action">Delete</button>
                                </div>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- Add Patient modal (UI only) --}}
        <div id="patient-create-modal" class="modal-backdrop" style="display: none;">
            <div class="modal-panel">
                <h3 style="margin:0 0 12px 0;font-size:18px;font-weight:600;">Add Patient</h3>
                <div style="margin-top: 4px; display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px;">
                    <div>
                        <label style="display:block;font-size:13px;margin-bottom:4px;">Full Name</label>
                        <input type="text" placeholder="Enter full name" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #d1d5db;font-size:14px;">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;margin-bottom:4px;">Phone</label>
                        <input type="text" placeholder="+961 ..." style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #d1d5db;font-size:14px;">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;margin-bottom:4px;">Age</label>
                        <input type="number" placeholder="Age" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #d1d5db;font-size:14px;">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;margin-bottom:4px;">Gender</label>
                        <select style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #d1d5db;font-size:14px;">
                            <option selected disabled>Select gender</option>
                            <option>Male</option>
                            <option>Female</option>
                            <option>Other</option>
                        </select>
                    </div>
                </div>
                <div style="margin-top: 16px; display:flex; justify-content:flex-end; gap: 8px;">
                    <button type="button" class="btn-cancel" id="close-create-modal-btn">Cancel</button>
                    <button type="button" class="add-btn">Create Patient</button>
                </div>
            </div>
        </div>

        {{-- Edit Patient modal (UI only) --}}
        <div id="patient-edit-modal" class="modal-backdrop" style="display: none;">
            <div class="modal-panel">
                <h3 style="margin:0 0 12px 0;font-size:18px;font-weight:600;">Edit Patient</h3>
                <div style="margin-top: 4px; display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px;">
                    <div>
                        <label style="display:block;font-size:13px;margin-bottom:4px;">Full Name</label>
                        <input type="text" value="John Anderson" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #d1d5db;font-size:14px;">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;margin-bottom:4px;">Phone</label>
                        <input type="text" value="+961 71 123 456" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #d1d5db;font-size:14px;">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;margin-bottom:4px;">Age</label>
                        <input type="number" value="34" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #d1d5db;font-size:14px;">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;margin-bottom:4px;">Gender</label>
                        <select style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #d1d5db;font-size:14px;">
                            <option>Male</option>
                            <option>Female</option>
                            <option>Other</option>
                        </select>
                    </div>
                </div>
                <div style="margin-top: 16px; display:flex; justify-content:flex-end; gap: 8px;">
                    <button type="button" class="btn-cancel" id="close-edit-modal-btn">Cancel</button>
                    <button type="button" class="add-btn">Save Changes</button>
                </div>
            </div>
        </div>

        {{-- Delete confirmation modal (UI only) --}}
        <div id="patient-delete-modal" class="modal-backdrop" style="display: none;">
            <div class="modal-panel">
                <div class="confirm-dialog" style="margin-top:0;">
                    <span>Are you sure you want to delete this patient?</span>
                    <div class="confirm-dialog-actions">
                        <button type="button" class="btn-cancel" id="cancel-delete-btn">Cancel</button>
                        <button type="button" class="btn-danger">Delete</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/filament/filament/patients.js') }}"></script>
</x-filament::page>

