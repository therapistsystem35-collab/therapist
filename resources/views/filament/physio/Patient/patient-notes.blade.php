<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">

    <div class="page-container">
        <div class="page-actions">
            <button class="primary-btn">+ Add Note</button>
        </div>

        <div class="content-card">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Title</th>
                    <th>Preview</th>
                    <th>Related Case</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>Mar 10</td>
                    <td>Progress Note</td>
                    <td>Patient reports less night pain, improved overhead reach...</td>
                    <td>Shoulder Injury</td>
                    <td class="table-actions">
                        <button class="primary-btn small">View</button>
                        <button class="secondary-btn small">Edit</button>
                    </td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
</x-filament::page>

