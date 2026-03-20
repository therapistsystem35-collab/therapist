<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">

    <div class="page-container">
        <div class="page-actions">
            <button class="secondary-btn">New Folder</button>
            <button class="primary-btn">Upload File</button>
        </div>

        <div class="content-card">
            <div class="file-folders-row">
                <span class="folder-pill">Medical Images</span>
                <span class="folder-pill">Reports</span>
                <span class="folder-pill">Referrals</span>
                <span class="folder-pill">Custom Folder</span>
            </div>

            <table class="data-table">
                <thead>
                <tr>
                    <th>Name</th>
                    <th>Type</th>
                    <th>Folder</th>
                    <th>Upload Date</th>
                    <th>Size</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>MRI_Scan_March2.pdf</td>
                    <td>PDF</td>
                    <td>Medical Images</td>
                    <td>Mar 2</td>
                    <td>2.4 MB</td>
                    <td class="table-actions">
                        <button class="primary-btn small">View</button>
                        <button class="secondary-btn small">Download</button>
                    </td>
                </tr>
                <tr>
                    <td>Referral_Letter.docx</td>
                    <td>DOCX</td>
                    <td>Referrals</td>
                    <td>Mar 1</td>
                    <td>340 KB</td>
                    <td class="table-actions">
                        <button class="primary-btn small">View</button>
                        <button class="secondary-btn small">Download</button>
                    </td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
</x-filament::page>

