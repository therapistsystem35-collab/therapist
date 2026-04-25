<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">

    <div class="page-container">
        <div class="page-header">
            <div>
                <p class="page-eyebrow">Patient Folder</p>
                <h1 class="page-title">{{ $this->getTitle() }}</h1>
                <p class="page-subtitle">
                    {{ \App\Filament\Physio\Patients\Support\PatientFolderStore::descriptionFor($folderType) }}
                </p>
            </div>

            <div class="page-actions">
                @if ($folderType === 'notes')
                    <button class="primary-btn" type="button">+ Add Note</button>
                @else
                    <button class="secondary-btn" type="button">New Folder</button>
                    <button class="primary-btn" type="button">Upload File</button>
                @endif
            </div>
        </div>

        <div class="content-card">
            <table class="data-table">
                <thead>
                    @if ($folderType === 'notes')
                        <tr>
                            <th>Date</th>
                            <th>Title</th>
                            <th>Preview</th>
                            <th>Actions</th>
                        </tr>
                    @else
                        <tr>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Date</th>
                            <th>Size</th>
                            <th>Actions</th>
                        </tr>
                    @endif
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        @if ($folderType === 'notes')
                            <tr>
                                <td>{{ $item['date'] }}</td>
                                <td>{{ $item['title'] }}</td>
                                <td>{{ $item['preview'] }}</td>
                                <td class="table-actions">
                                    <button class="primary-btn small" type="button">View</button>
                                    <button class="secondary-btn small" type="button">Edit</button>
                                </td>
                            </tr>
                        @else
                            <tr>
                                <td>{{ $item['name'] }}</td>
                                <td>{{ $item['type'] }}</td>
                                <td>{{ $item['date'] }}</td>
                                <td>{{ $item['size'] }}</td>
                                <td class="table-actions">
                                    <button class="primary-btn small" type="button">View</button>
                                    <button class="secondary-btn small" type="button">Download</button>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="{{ $folderType === 'notes' ? 4 : 5 }}">
                                <div class="table-empty-state">No items in this folder yet.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament::page>
