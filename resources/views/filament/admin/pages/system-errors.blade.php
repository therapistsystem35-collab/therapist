@php
    $errorRowsById = collect($errors->items())
        ->mapWithKeys(static function (array $row): array {
            return [
                (string) $row['id'] => [
                    'id' => (int) $row['id'],
                    'datetime_full' => (string) $row['datetime_full'],
                    'url' => (string) $row['url'],
                    'user' => (string) $row['user'],
                    'message_stack_trace' => (string) $row['message_stack_trace'],
                ],
            ];
        })
        ->all();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/system-errors.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/system-errors.css')) }}" rel="stylesheet">
    @endpush

    <script
        type="application/json"
        id="system-errors-rows-payload"
        wire:key="system-errors-rows-{{ collect($errors->items())->pluck('id')->join('-') }}-{{ $errors->currentPage() }}"
    >@json($errorRowsById)</script>

    <div
        class="system-errors-page"
        x-data="{
            viewOpen: false,
            viewingError: null,
            rowsById: {},
            syncRowsById() {
                var el = document.getElementById('system-errors-rows-payload');
                if (!el || !el.textContent) {
                    return;
                }
                try {
                    this.rowsById = JSON.parse(el.textContent);
                } catch (error) {
                    // keep existing map
                }
            },
            openViewById(id) {
                var row = this.rowsById[String(id)] || this.rowsById[id];
                if (!row) {
                    return;
                }
                this.viewingError = row;
                this.viewOpen = true;
            },
            closeViewErrorModal() {
                this.viewOpen = false;
                this.viewingError = null;
            },
        }"
        x-init="
            syncRowsById();
            const onErrorRowsUpdated = () => syncRowsById();
            document.addEventListener('livewire:morph.updated', onErrorRowsUpdated);
            document.addEventListener('livewire:navigated', onErrorRowsUpdated);
        "
        x-effect="document.body.style.overflow = viewOpen ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="System Errors"
            subtitle="Operational exceptions and failure events persisted in the application database."
        />

        <section class="system-errors-page__panel" aria-label="System errors">
            @if ($errors->isEmpty())
                <div class="system-errors-page__empty">
                    <x-filament::icon icon="heroicon-o-exclamation-triangle" aria-hidden="true" />
                    <p class="system-errors-page__empty-title">No system errors recorded yet.</p>
                    <p>Uncaught exceptions and operational failures will appear here.</p>
                </div>
            @else
                <div class="system-errors-page__table-wrap" role="region" aria-label="System errors table" tabindex="0">
                    <table class="system-errors-page__table">
                        <thead>
                            <tr>
                                <th scope="col">When</th>
                                <th scope="col">User</th>
                                <th scope="col">URL</th>
                                <th scope="col">Preview</th>
                                <th scope="col">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($errors as $row)
                                <tr wire:key="system-error-{{ $row['id'] }}">
                                    <td>
                                        <span class="system-errors-page__meta">{{ $row['datetime_full'] }}</span>
                                    </td>
                                    <td>{{ $row['user'] }}</td>
                                    <td>
                                        <span class="system-errors-page__meta">{{ \Illuminate\Support\Str::limit($row['url'], 48) }}</span>
                                    </td>
                                    <td>
                                        <span class="system-errors-page__preview">{{ $row['preview'] }}</span>
                                    </td>
                                    <td>
                                        <button
                                            type="button"
                                            class="system-errors-page__details-button"
                                            x-on:click="openViewById({{ (int) $row['id'] }})"
                                            aria-label="View error #{{ $row['id'] }}"
                                        >
                                            View
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($errors->hasPages())
                    <div class="system-errors-page__pagination">
                        {{ $errors->links() }}
                    </div>
                @endif
            @endif
        </section>

        <div wire:ignore x-trap.inert.noscroll="viewOpen">
            @include('filament.admin.pages.partials.view-system-error-modal')
        </div>
    </div>
</x-filament::page>
