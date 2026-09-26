@php
    $locationRowsById = $locationRowsById ?? [];
    $locations = $locations ?? collect();
    $appointmentRemindersEnabled = (bool) ($appointmentRemindersEnabled ?? false);
@endphp

<div
    class="physio-settings-locations-island"
    x-data="{
        livewireId: @js($this->getId()),
        locationFormModalOpen: false,
        locationFormSubmitting: false,
        editingLocationIdLocal: null,
        locationDraft: { name: '', address: '', phone: '', maps_url: '', is_default: false },
        locationRowsById: @js($locationRowsById),
        locationsCount: @js($locations->count()),
        locationFormExampleAddress: @js($locationFormExampleAddress),
        locationFormExamplePhone: @js($locationFormExamplePhone),
        locationDeleteConfirmOpen: false,
        locationDeleteSubmitting: false,
        pendingDeleteLocationId: null,
        pendingDeleteLocationName: '',
        wire() {
            return window.Livewire?.find(this.livewireId);
        },
        syncLocationRowsById() {
            const el = document.getElementById('physio-location-rows-payload');
            if (! el || ! el.textContent) {
                return;
            }
            try {
                this.locationRowsById = JSON.parse(el.textContent);
                this.locationsCount = Object.keys(this.locationRowsById).length;
            } catch (error) {
                // keep existing map
            }
        },
        defaultLocationDraft() {
            return {
                name: '',
                address: '',
                phone: '',
                maps_url: '',
                is_default: this.locationsCount === 0,
            };
        },
        mapRowToLocationDraft(row) {
            return {
                name: row.name || '',
                address: row.address || '',
                phone: row.phone || '',
                maps_url: row.maps_url || '',
                is_default: !! row.is_default,
            };
        },
        openCreateLocation() {
            this.editingLocationIdLocal = null;
            this.locationDraft = {
                ...this.defaultLocationDraft(),
                address: this.locationFormExampleAddress,
                phone: this.locationFormExamplePhone,
            };
            this.locationFormModalOpen = true;
        },
        openEditLocationById(locationId) {
            const row = this.locationRowsById[String(locationId)] || this.locationRowsById[locationId];
            if (! row) {
                return;
            }
            this.editingLocationIdLocal = Number(row.id);
            this.locationDraft = this.mapRowToLocationDraft(row);
            this.locationFormModalOpen = true;
        },
        closeLocationForm() {
            if (this.locationFormSubmitting) {
                return;
            }
            this.locationFormModalOpen = false;
            this.editingLocationIdLocal = null;
            this.locationDraft = this.defaultLocationDraft();
            this.wire()?.call('resetLocationForm');
        },
        closeLocationFormFromServer() {
            this.locationFormModalOpen = false;
            this.editingLocationIdLocal = null;
            this.locationDraft = this.defaultLocationDraft();
        },
        submitLocationForm(formEl) {
            if (this.locationFormSubmitting || (formEl && ! formEl.reportValidity())) {
                return;
            }
            const component = this.wire();
            if (! component) {
                return;
            }
            this.locationFormSubmitting = true;
            component.call('saveLocationFromClient', this.editingLocationIdLocal, this.locationDraft)
                .catch(() => {})
                .finally(() => {
                    this.locationFormSubmitting = false;
                });
        },
        requestLocationDelete(locationId, locationName) {
            this.pendingDeleteLocationId = locationId;
            this.pendingDeleteLocationName = locationName;
            this.locationDeleteConfirmOpen = true;
        },
        cancelLocationDelete() {
            if (this.locationDeleteSubmitting) {
                return;
            }
            this.locationDeleteConfirmOpen = false;
            this.pendingDeleteLocationId = null;
            this.pendingDeleteLocationName = '';
        },
        confirmLocationDelete() {
            if (this.locationDeleteSubmitting || ! this.pendingDeleteLocationId) {
                return;
            }
            const component = this.wire();
            if (! component) {
                return;
            }
            this.locationDeleteSubmitting = true;
            component.call('deleteLocation', this.pendingDeleteLocationId)
                .catch(() => {})
                .finally(() => {
                    this.locationDeleteSubmitting = false;
                });
        },
    }"
    x-init="
        syncLocationRowsById();
        const onLocationRowsUpdated = () => syncLocationRowsById();
        document.addEventListener('livewire:morph.updated', onLocationRowsUpdated);
        document.addEventListener('livewire:navigated', onLocationRowsUpdated);
    "
    x-on:close-physio-location-form-modal.window="closeLocationFormFromServer()"
    x-on:close-physio-location-delete-confirm-modal.window="locationDeleteConfirmOpen = false; pendingDeleteLocationId = null; pendingDeleteLocationName = ''"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('physio-settings-locations', (locationFormModalOpen || locationDeleteConfirmOpen))"
>
    <script
        type="application/json"
        id="physio-location-rows-payload"
        wire:key="physio-location-rows-{{ collect($locationRowsById)->keys()->join('-') }}-{{ count($locationRowsById) }}"
    >@json($locationRowsById)</script>

    @include('filament.physio.pages.settings.partials.locations-panel')

    <div wire:ignore>
        @include('filament.physio.pages.partials.location-form-modal')
    </div>

    <x-confirm-modal
        title="Delete location?"
        subtitle="This only works when the location is safe to remove."
        alpine-show="locationDeleteConfirmOpen"
        alpine-close-method="cancelLocationDelete()"
        lock-when="locationDeleteSubmitting"
        dialog-id="physio-location-delete"
        variant="alert"
    >
        <p class="tm-confirm-text">
            Delete <strong x-text="pendingDeleteLocationName"></strong>? Existing guard rails will block deletion if it is the last, default, or has future appointments.
        </p>

        <x-slot:footer>
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="cancelLocationDelete()"
                x-bind:disabled="locationDeleteSubmitting"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-on:click="confirmLocationDelete()"
                x-bind:disabled="locationDeleteSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="locationDeleteSubmitting"
                    idle-label="Delete location"
                    busy-label="Deleting…"
                />
            </button>
        </x-slot:footer>
    </x-confirm-modal>
</div>
