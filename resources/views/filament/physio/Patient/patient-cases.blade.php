<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">

    <div class="page-container">
        <div class="page-actions">
            <button class="primary-btn">+ New Case</button>
        </div>

        <div class="content-card">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Case Name</th>
                    <th>Status</th>
                    <th>Start Date</th>
                    <th>Last Session</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>Case #1 — Shoulder Injury</td>
                    <td><span class="badge active">Active</span></td>
                    <td>Feb 20</td>
                    <td>Mar 10</td>
                    <td class="table-actions">
                        <button
                            type="button"
                            class="primary-btn small"
                            data-nav-url="{{ \App\Filament\Physio\Patients\Pages\PatientCaseDetails::getUrl(['patient_id' => request()->get('patient_id', 1)], panel: 'physio') }}"
                        >
                            View
                        </button>
                        <button type="button" class="secondary-btn small">Edit</button>
                    </td>
                </tr>
                <tr>
                    <td>Case #2 — Knee Pain</td>
                    <td><span class="badge completed">Completed</span></td>
                    <td>Jan 5</td>
                    <td>Jan 28</td>
                    <td class="table-actions">
                        <button
                            type="button"
                            class="primary-btn small"
                            data-nav-url="{{ \App\Filament\Physio\Patients\Pages\PatientCaseDetails::getUrl(['patient_id' => request()->get('patient_id', 1)], panel: 'physio') }}"
                        >
                            View
                        </button>
                        <button type="button" class="secondary-btn small">Edit</button>
                    </td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
    <script src="{{ asset('js/filament/filament/patient-cases.js') }}"></script>
</x-filament::page>

