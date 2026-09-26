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
        locationDraft: { name: '', address: '', phone: '', maps_url: '', latitude: '', longitude: '', is_default: false },
        pinCapture: { status: 'idle', latitude: '', longitude: '', accuracy: null, reason: '' },
        pinCaptureToken: 0,
        // The pin and the link fill each other. autoMapsUrl is the link written
        // from a pin; pinFromLink marks a pin read from a pasted link.
        autoMapsUrl: '',
        pinFromLink: false,
        linkPin: { status: 'idle', token: 0, timer: null },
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
                latitude: '',
                longitude: '',
                is_default: this.locationsCount === 0,
            };
        },
        mapRowToLocationDraft(row) {
            return {
                name: row.name || '',
                address: row.address || '',
                phone: row.phone || '',
                maps_url: row.maps_url || '',
                latitude: row.latitude || '',
                longitude: row.longitude || '',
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
            this.resetPinCapture();
            this.resetPinSync();
            this.locationFormModalOpen = true;
        },
        openEditLocationById(locationId) {
            const row = this.locationRowsById[String(locationId)] || this.locationRowsById[locationId];
            if (! row) {
                return;
            }
            this.editingLocationIdLocal = Number(row.id);
            this.locationDraft = this.mapRowToLocationDraft(row);
            this.resetPinCapture();
            this.resetPinSync();
            this.locationFormModalOpen = true;
        },
        closeLocationForm() {
            if (this.locationFormSubmitting) {
                return;
            }
            this.locationFormModalOpen = false;
            this.editingLocationIdLocal = null;
            this.locationDraft = this.defaultLocationDraft();
            this.resetPinCapture();
            this.resetPinSync();
            this.wire()?.call('resetLocationForm');
        },
        closeLocationFormFromServer() {
            this.locationFormModalOpen = false;
            this.editingLocationIdLocal = null;
            this.locationDraft = this.defaultLocationDraft();
            this.resetPinCapture();
            this.resetPinSync();
        },
        pinMapsUrl(latitude, longitude) {
            return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(latitude + ',' + longitude);
        },
        pinLabel(latitude, longitude) {
            // Five decimals is about a metre; the full value is still what gets saved.
            const round = (value) => {
                const number = Number(value);
                return Number.isFinite(number) ? number.toFixed(5) : String(value);
            };
            return round(latitude) + ', ' + round(longitude);
        },
        draftHasPin() {
            return String(this.locationDraft.latitude || '') !== '' && String(this.locationDraft.longitude || '') !== '';
        },
        resetPinSync() {
            clearTimeout(this.linkPin.timer);
            this.linkPin = { status: 'idle', token: this.linkPin.token + 1, timer: null };
            this.pinFromLink = false;
            this.autoMapsUrl = this.draftHasPin()
                && this.locationDraft.maps_url === this.pinMapsUrl(this.locationDraft.latitude, this.locationDraft.longitude)
                ? this.locationDraft.maps_url
                : '';
        },
        setDraftPin(latitude, longitude) {
            this.locationDraft.latitude = latitude;
            this.locationDraft.longitude = longitude;
            this.autoMapsUrl = this.pinMapsUrl(latitude, longitude);
            this.locationDraft.maps_url = this.autoMapsUrl;
            clearTimeout(this.linkPin.timer);
            this.linkPin = { status: 'idle', token: this.linkPin.token + 1, timer: null };
        },
        onMapsUrlInput() {
            clearTimeout(this.linkPin.timer);
            const token = ++this.linkPin.token;
            const link = String(this.locationDraft.maps_url || '').trim();
            if (link === '' || link === this.autoMapsUrl) {
                if (link === '' && this.pinFromLink) {
                    this.locationDraft.latitude = '';
                    this.locationDraft.longitude = '';
                    this.pinFromLink = false;
                }
                if (link === '') {
                    this.autoMapsUrl = '';
                }
                this.linkPin.status = 'idle';
                return;
            }
            this.linkPin.status = 'resolving';
            this.linkPin.timer = setTimeout(() => {
                const component = this.wire();
                if (! component) {
                    this.linkPin.status = 'idle';
                    return;
                }
                component.call('pinFromMapsUrl', link)
                    .then((pin) => {
                        if (token !== this.linkPin.token) {
                            return;
                        }
                        if (pin && pin.latitude && pin.longitude) {
                            this.autoMapsUrl = '';
                            this.locationDraft.latitude = String(pin.latitude);
                            this.locationDraft.longitude = String(pin.longitude);
                            this.pinFromLink = true;
                            this.resetPinCapture();
                            this.linkPin.status = 'idle';
                        } else {
                            this.linkPin.status = 'failed';
                        }
                    })
                    .catch(() => {
                        if (token === this.linkPin.token) {
                            this.linkPin.status = 'failed';
                        }
                    });
            }, 600);
        },
        resetPinCapture() {
            // Bumping the token makes any in-flight capture land on nothing.
            this.pinCaptureToken++;
            this.pinCapture = { status: 'idle', latitude: '', longitude: '', accuracy: null, reason: '' };
        },
        captureCurrentLocation() {
            if (this.pinCapture.status === 'locating') {
                return;
            }
            if (typeof window.theralinkCaptureCoordinates !== 'function') {
                this.pinCapture = { status: 'failed', latitude: '', longitude: '', accuracy: null, reason: 'unsupported' };
                return;
            }
            const token = ++this.pinCaptureToken;
            this.pinCapture = { status: 'locating', latitude: '', longitude: '', accuracy: null, reason: '' };
            window.theralinkCaptureCoordinates()
                .then((result) => {
                    if (token !== this.pinCaptureToken) {
                        return;
                    }
                    this.pinCapture = result && result.ok
                        ? { status: 'confirm', latitude: result.latitude, longitude: result.longitude, accuracy: result.accuracy, reason: '' }
                        : { status: 'failed', latitude: '', longitude: '', accuracy: null, reason: (result && result.reason) || 'unavailable' };
                })
                .catch(() => {
                    if (token === this.pinCaptureToken) {
                        this.pinCapture = { status: 'failed', latitude: '', longitude: '', accuracy: null, reason: 'unavailable' };
                    }
                });
        },
        acceptCapturedPin() {
            if (this.pinCapture.status !== 'confirm') {
                return;
            }
            this.pinFromLink = false;
            this.setDraftPin(this.pinCapture.latitude, this.pinCapture.longitude);
            this.resetPinCapture();
        },
        removeDraftPin() {
            // The pin and the link describe one place, so they go together.
            this.locationDraft.maps_url = '';
            this.locationDraft.latitude = '';
            this.locationDraft.longitude = '';
            this.autoMapsUrl = '';
            this.pinFromLink = false;
            clearTimeout(this.linkPin.timer);
            this.linkPin = { status: 'idle', token: this.linkPin.token + 1, timer: null };
            this.resetPinCapture();
        },
        pinCaptureFailureMessage() {
            switch (this.pinCapture.reason) {
                case 'denied':
                    return 'Location access is turned off for this site. You can paste a Maps link instead.';
                case 'timeout':
                    return 'Finding your location took too long. Try again, or paste a Maps link instead.';
                case 'insecure':
                case 'unsupported':
                    return 'This browser cannot share your location here. You can paste a Maps link instead.';
                default:
                    return 'Your location is not available on this device. You can paste a Maps link instead.';
            }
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
