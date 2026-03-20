<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">

    <div class="page-container">
        <div class="page-actions">
            <button class="primary-btn">Assign Template</button>
        </div>

        <div class="content-card">
            <table class="data-table">
                <thead>
                <tr>
                    <th>Template Name</th>
                    <th>Related Case</th>
                    <th>Filled Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>Pain Assessment</td>
                    <td>Shoulder Injury</td>
                    <td>Mar 10</td>
                    <td><span class="badge completed">Completed</span></td>
                    <td class="table-actions"><button class="primary-btn small">View Response</button></td>
                </tr>
                <tr>
                    <td>Initial Intake</td>
                    <td>General</td>
                    <td>Feb 20</td>
                    <td><span class="badge completed">Completed</span></td>
                    <td class="table-actions"><button class="primary-btn small">View Response</button></td>
                </tr>
                <tr>
                    <td>Follow-up Form</td>
                    <td>Shoulder Injury</td>
                    <td>—</td>
                    <td><span class="badge completed">Not Filled</span></td>
                    <td class="table-actions"><button class="secondary-btn small">Send / Fill</button></td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
</x-filament::page>

