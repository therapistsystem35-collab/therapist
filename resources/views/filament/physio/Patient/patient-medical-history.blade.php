<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">

    <div class="page-container">
        <div class="page-actions">
            <button class="primary-btn">+ Add Record</button>
        </div>

        <div class="content-card">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Record Type</th>
                    <th>Title</th>
                    <th>Date</th>
                    <th>Source</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>Surgery</td>
                    <td>Rotator cuff surgery</td>
                    <td>2025-10-05</td>
                    <td>Uploaded Report</td>
                    <td class="table-actions"><button class="primary-btn small">View</button></td>
                </tr>
                <tr>
                    <td>Condition</td>
                    <td>Chronic back pain</td>
                    <td>2024-08-12</td>
                    <td>Intake Form</td>
                    <td class="table-actions"><button class="primary-btn small">View</button></td>
                </tr>
                <tr>
                    <td>Allergy</td>
                    <td>Penicillin</td>
                    <td>2023-04-03</td>
                    <td>Therapist Note</td>
                    <td class="table-actions"><button class="primary-btn small">View</button></td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
</x-filament::page>

