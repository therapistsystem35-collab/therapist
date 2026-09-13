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
        wire:key="system-errors-rows-{{ collect($errors->items())->pluck('id')->join('-') }}-{{ $errors->currentPage() }}-{{ md5($this->search) }}"
    >@json($errorRowsById)</script>

    <div
        class="system-errors-page"
        x-data="{
            viewOpen: false,
            viewingError: null,
            rowsById: {},
            deleteConfirmOpen: false,
            deleteSubmitting: false,
            pendingDeleteId: null,
            clearAllConfirmOpen: false,
            clearAllSubmitting: false,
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
                if (this.deleteSubmitting) {
                    return;
                }
                this.viewOpen = false;
                this.viewingError = null;
            },
            requestDelete(id) {
                this.pendingDeleteId = id;
                this.deleteConfirmOpen = true;
            },
            cancelDelete() {
                if (this.deleteSubmitting) {
                    return;
                }
                this.deleteConfirmOpen = false;
                this.pendingDeleteId = null;
            },
            confirmDelete() {
                if (this.deleteSubmitting || ! this.pendingDeleteId) {
                    return;
                }
                this.deleteSubmitting = true;
                const id = this.pendingDeleteId;
                $wire.deleteError(id)
                    .catch(() => {})
                    .finally(() => {
                        this.deleteSubmitting = false;
                        this.deleteConfirmOpen = false;
                        this.pendingDeleteId = null;
                        if (this.viewingError && Number(this.viewingError.id) === Number(id)) {
                            this.closeViewErrorModal();
                        }
                    });
            },
            requestClearAll() {
                this.clearAllConfirmOpen = true;
            },
            cancelClearAll() {
                if (this.clearAllSubmitting) {
                    return;
                }
                this.clearAllConfirmOpen = false;
            },
            confirmClearAll() {
                if (this.clearAllSubmitting) {
                    return;
                }
                this.clearAllSubmitting = true;
                $wire.clearAllErrors()
                    .catch(() => {})
                    .finally(() => {
                        this.clearAllSubmitting = false;
                        this.clearAllConfirmOpen = false;
                        this.closeViewErrorModal();
                    });
            },
        }"
        x-init="
            syncRowsById();
            const onErrorRowsUpdated = () => syncRowsById();
            document.addEventListener('livewire:morph.updated', onErrorRowsUpdated);
            document.addEventListener('livewire:navigated', onErrorRowsUpdated);
        "
        x-effect="window.theralinkBodyScrollLock?.syncOwner('system-errors', (viewOpen || deleteConfirmOpen || clearAllConfirmOpen))"
    >
        <x-ui.admin-page-header
            title="System Errors"
            subtitle="Operational exceptions and failure events persisted in the application database."
        />

        <div class="system-errors-page__toolbar">
            <label class="system-errors-page__search">
                <span class="sr-only">Search errors</span>
                <input
                    type="search"
                    class="system-errors-page__search-input"
                    placeholder="Search message or URL…"
                    wire:model.live.debounce.300ms="search"
                />
            </label>
            <button
                type="button"
                class="system-errors-page__danger-button"
                x-on:click="requestClearAll()"
                x-bind:disabled="{{ $errors->total() === 0 ? 'true' : 'false' }}"
            >
                Clear all
            </button>
        </div>

        <section class="system-errors-page__panel" aria-label="System errors">
            @if ($errors->isEmpty())
                <x-ui.empty-state
                    title="{{ filled($this->search) ? 'No matching system errors' : 'No system errors recorded yet' }}"
                    description="{{ filled($this->search) ? 'Try a different search term.' : 'Uncaught exceptions and operational failures will appear here.' }}"
                    icon="exclamation-triangle"
                />
            @else
                <div
                    class="system-errors-page__table-wrap"
                    role="region"
                    aria-label="System errors table"
                    tabindex="0"
                    wire:loading.class="is-loading"
                    wire:target="search,deleteError,clearAllErrors"
                >
                    <x-loading.table-overlay target="search,deleteError,clearAllErrors" />
                    <table class="system-errors-page__table">
                        <thead>
                            <tr>
                                <th scope="col">When</th>
                                <th scope="col">User</th>
                                <th scope="col">URL</th>
                                <th scope="col">Preview</th>
                                <th scope="col">Actions</th>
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
                                        <div class="system-errors-page__actions">
                                            <button
                                                type="button"
                                                class="system-errors-page__details-button"
                                                x-on:click="openViewById({{ (int) $row['id'] }})"
                                                aria-label="View error #{{ $row['id'] }}"
                                            >
                                                View
                                            </button>
                                            <button
                                                type="button"
                                                class="system-errors-page__delete-button"
                                                x-on:click="requestDelete({{ (int) $row['id'] }})"
                                                aria-label="Delete error #{{ $row['id'] }}"
                                            >
                                                Delete
                                            </button>
                                        </div>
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

        <div wire:ignore>
            @include('filament.admin.pages.partials.view-system-error-modal')

            <x-confirm-modal
                title="Delete this error?"
                alpine-show="deleteConfirmOpen"
                alpine-close-method="cancelDelete"
                lock-when="deleteSubmitting"
                dialog-id="system-error-delete"
                variant="alert"
            >
                <p class="tm-confirm-text">
                    Remove this system error record? This cannot be undone.
                </p>
                <x-slot:footer>
                    <button
                        type="button"
                        class="tm-btn tm-btn--cancel"
                        x-bind:disabled="deleteSubmitting"
                        x-on:click="cancelDelete()"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="tm-btn tm-btn--danger"
                        x-bind:disabled="deleteSubmitting"
                        x-on:click="confirmDelete()"
                    >
                        <x-loading.busy-button
                            alpine-busy="deleteSubmitting"
                            idle-label="Delete"
                            busy-label="Deleting…"
                        />
                    </button>
                </x-slot:footer>
            </x-confirm-modal>

            <x-confirm-modal
                title="Clear all errors?"
                alpine-show="clearAllConfirmOpen"
                alpine-close-method="cancelClearAll"
                lock-when="clearAllSubmitting"
                dialog-id="system-error-clear-all"
                variant="alert"
            >
                <p class="tm-confirm-text">
                    Delete every system error record? Scheduled prune also removes rows older than the retention window.
                </p>
                <x-slot:footer>
                    <button
                        type="button"
                        class="tm-btn tm-btn--cancel"
                        x-bind:disabled="clearAllSubmitting"
                        x-on:click="cancelClearAll()"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="tm-btn tm-btn--danger"
                        x-bind:disabled="clearAllSubmitting"
                        x-on:click="confirmClearAll()"
                    >
                        <x-loading.busy-button
                            alpine-busy="clearAllSubmitting"
                            idle-label="Clear all"
                            busy-label="Clearing…"
                        />
                    </button>
                </x-slot:footer>
            </x-confirm-modal>
        </div>
    </div>
</x-filament::page>
