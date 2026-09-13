<x-filament::page>
    @include('filament.physio.patients._responsive-utils')
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/patients.css') }}" rel="stylesheet">
    @endpush

    <div class="page-container patient-folder-page">
        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        @if ($this->patient)
            @include('filament.physio.patients.partials.mobile-record-nav')
        @endif

        <div class="page-header flex! flex-col md:flex-row md:items-start! md:justify-between! gap-3">
            <div>
                <p class="page-eyebrow">Patient Folder</p>
                <h1 class="page-title text-xl! md:text-2xl!">{{ $this->getTitle() }}</h1>
                <p class="page-subtitle">
                    {{ \App\Filament\Physio\Patients\Support\PatientFolderStore::descriptionFor($folderType) }}
                </p>
            </div>

            <div class="page-actions flex! flex-col md:flex-row gap-2 w-full md:w-auto">
                @if ($folderType === 'notes')
                    <button class="primary-btn w-full! md:w-auto! min-h-[44px] md:min-h-0" type="button">+ Add Note</button>
                @else
                    <button class="secondary-btn w-full! md:w-auto! min-h-[44px] md:min-h-0" type="button">New Folder</button>
                    <button class="primary-btn w-full! md:w-auto! min-h-[44px] md:min-h-0" type="button">Upload File</button>
                @endif
            </div>
        </div>

        <div class="content-card overflow-x-auto">
            <table class="data-table patient-mobile-table">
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
                                <td data-label="Date">{{ $item['date'] }}</td>
                                <td data-label="Title">{{ $item['title'] }}</td>
                                <td data-label="Preview">{{ $item['preview'] }}</td>
                                <td class="table-actions" data-label="Actions">
                                    <button class="primary-btn small min-h-[44px] md:min-h-0" type="button">View</button>
                                    <button class="secondary-btn small min-h-[44px] md:min-h-0" type="button">Edit</button>
                                </td>
                            </tr>
                        @else
                            <tr>
                                <td data-label="Name">{{ $item['name'] }}</td>
                                <td data-label="Type">{{ $item['type'] }}</td>
                                <td data-label="Date">{{ $item['date'] }}</td>
                                <td data-label="Size">{{ $item['size'] }}</td>
                                <td class="table-actions" data-label="Actions">
                                    <button class="primary-btn small min-h-[44px] md:min-h-0" type="button">View</button>
                                    <button class="secondary-btn small min-h-[44px] md:min-h-0" type="button">Download</button>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="{{ $folderType === 'notes' ? 4 : 5 }}">
                                <x-ui.empty-state
                                    title="No items yet"
                                    description="Nothing in this folder yet."
                                    icon="folder-open"
                                    size="compact"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament::page>
