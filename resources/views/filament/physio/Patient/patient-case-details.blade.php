<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">

    <div class="page-container">
        <div class="page-actions">
            <button class="secondary-btn">Edit Case</button>
            <button class="secondary-btn">Archive Case</button>
            <button class="primary-btn">+ New Session</button>
        </div>

        <div class="content-card">
            <div class="case-details-header">
                <div>
                    <h3 class="section-title" style="margin-bottom:4px;">Case: Shoulder Injury</h3>
                    <p class="case-meta">
                        Status: <span class="badge active">Active</span> • Start Date: <span>Feb 20</span>
                    </p>
                </div>
            </div>

            <div class="case-nav">
                <button class="case-nav-btn active">Sessions</button>
                <button class="case-nav-btn">Templates</button>
                <button class="case-nav-btn">Files</button>
                <button class="case-nav-btn">Notes</button>
            </div>

            <div class="panel-header-row">
                <h3>Sessions</h3>
                <button class="primary-btn">+ New Session</button>
            </div>

            <table class="data-table">
                <thead>
                <tr>
                    <th>Session Date</th>
                    <th>Pain Level</th>
                    <th>Notes Preview</th>
                    <th>Template Used</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>Mar 10</td>
                    <td>4/10</td>
                    <td>Pain reduced, improved ROM.</td>
                    <td>Pain Assessment</td>
                    <td class="table-actions">
                        <button class="primary-btn small">View</button>
                        <button class="secondary-btn small">Edit</button>
                    </td>
                </tr>
                <tr>
                    <td>Mar 05</td>
                    <td>7/10</td>
                    <td>High pain, restricted movement.</td>
                    <td>Initial Assessment</td>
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

