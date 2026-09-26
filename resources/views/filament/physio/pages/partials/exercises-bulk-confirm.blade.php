{{--
    "Activate / Deactivate all matching filters" confirmations for per-therapist
    visibility on the physio exercises page. Styles live in the page CSS file.
    Counts come from the server preview over the same filtered query the write uses.
--}}
@foreach ([false, true] as $bulkIsActive)
    <x-confirm-modal
        :title="$bulkIsActive ? 'Activate all matching filters?' : 'Deactivate all matching filters?'"
        alpine-show="bulkConfirm.open && bulkConfirm.isActive === {{ $bulkIsActive ? 'true' : 'false' }}"
        alpine-close-method="closeFilterBulkConfirm()"
        lock-when="bulkConfirm.submitting"
        :dialog-id="$bulkIsActive ? 'exercises-bulk-activate' : 'exercises-bulk-deactivate'"
    >
        <p class="tm-confirm-text" x-show="bulkConfirm.loading">Counting matching exercises…</p>
        <div x-show="!bulkConfirm.loading" x-cloak>
            <p class="tm-confirm-text" x-show="bulkConfirm.total > 0">
                {{ $bulkIsActive ? 'This activates' : 'This deactivates' }}
                <strong class="tm-confirm-name" x-text="pluralExercises(bulkConfirm.total)"></strong>:
                <span x-text="filterScopeDescription"></span>.
            </p>
            <p class="tm-confirm-text" x-show="bulkConfirm.total === 0">
                Every exercise matching these filters is already {{ $bulkIsActive ? 'active' : 'inactive' }}. Nothing will change.
            </p>
            <ul class="exercises-page__bulk-counts" x-show="bulkConfirm.total > 0">
                <li>
                    <strong x-text="formatCount(bulkConfirm.defaultCount)"></strong>
                    default library <span x-text="bulkConfirm.defaultCount === 1 ? 'exercise' : 'exercises'"></span>
                    <span class="exercises-page__bulk-counts-note">(changes your view only)</span>
                </li>
                <li>
                    <strong x-text="formatCount(bulkConfirm.customCount)"></strong>
                    of your own <span x-text="bulkConfirm.customCount === 1 ? 'exercise' : 'exercises'"></span>
                </li>
            </ul>
            @if ($bulkIsActive)
                <p class="tm-confirm-hint" x-show="bulkConfirm.libraryModeChanged" x-cloak>
                    This turns the default exercise library back on. You can change it again in Settings.
                </p>
            @else
                <p class="tm-confirm-hint" x-show="bulkConfirm.libraryModeChanged" x-cloak>
                    This turns the default exercise library off. You can turn it back on in Settings.
                </p>
                <p class="tm-confirm-hint">
                    Exercises already in patient sessions stay there. Deactivated exercises cannot be newly assigned.
                </p>
            @endif
        </div>

        <x-slot name="footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="bulkConfirm.submitting"
                x-on:click="closeFilterBulkConfirm()"
            >
                Cancel
            </button>
            <button
                type="button"
                @class(['tm-btn', 'tm-btn--primary' => $bulkIsActive, 'tm-btn--danger' => ! $bulkIsActive])
                x-bind:disabled="bulkConfirm.loading || bulkConfirm.submitting || bulkConfirm.total === 0"
                x-on:click="confirmFilterBulk()"
            >
                <x-loading.busy-button
                    alpine-busy="bulkConfirm.submitting"
                    :idle-label="$bulkIsActive ? 'Activate' : 'Deactivate'"
                    :busy-label="$bulkIsActive ? 'Activating…' : 'Deactivating…'"
                />
            </button>
        </x-slot>
    </x-confirm-modal>
@endforeach
