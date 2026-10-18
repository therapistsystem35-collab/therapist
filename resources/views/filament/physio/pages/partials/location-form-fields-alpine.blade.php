<div class="tm-section">
    <div class="tm-grid">
        <div class="tm-field">
            <label for="appointment-location-name" class="tm-label">
                Location name <span class="tm-required">*</span>
            </label>
            <input
                id="appointment-location-name"
                type="text"
                class="tm-input"
                required
                minlength="2"
                maxlength="120"
                placeholder="e.g. Downtown clinic"
                x-model="locationDraft.name"
            />
        </div>

        <div class="tm-field">
            <label for="appointment-location-phone" class="tm-label">
                Clinic phone
            </label>
            <input
                id="appointment-location-phone"
                type="tel"
                class="tm-input"
                maxlength="40"
                placeholder="e.g. +961 70 111 111"
                x-bind:value="typeof window.theralinkFormatTelInputDisplay === 'function' ? window.theralinkFormatTelInputDisplay(locationDraft.phone) : locationDraft.phone"
                x-on:input="
                    locationDraft.phone = window.theralinkNormalizeTelCompact($event.target.value);
                    $event.target.value = window.theralinkFormatTelInputDisplay(locationDraft.phone);
                "
            />
        </div>

        <div class="tm-field tm-field--full">
            <label for="appointment-location-address" class="tm-label">
                Address
            </label>
            <textarea
                id="appointment-location-address"
                class="tm-input appt-location-textarea"
                maxlength="500"
                rows="3"
                placeholder="e.g. 123 Hamra Street, Beirut"
                x-model="locationDraft.address"
            ></textarea>
        </div>
    </div>

    <section class="appt-location-pin" aria-labelledby="appointment-location-pin-title">
        <header class="appt-location-pin__header">
            <span class="appt-location-pin__header-icon" aria-hidden="true">
                <x-heroicon-o-map-pin />
            </span>
            <h3 id="appointment-location-pin-title" class="appt-location-pin__title">Map pin</h3>
            <span class="appt-location-pin__badge">Optional</span>
        </header>

        <div class="appt-location-pin__routes">
            {{-- Live capture: button until a pin exists, then the pin itself. --}}
            <div class="appt-location-pin__route">
                <span class="tm-label">Current location</span>

                <button
                    type="button"
                    class="appt-location-pin__capture"
                    x-show="! draftHasPin() && pinCapture.status !== 'confirm'"
                    x-on:click="captureCurrentLocation()"
                    x-bind:disabled="pinCapture.status === 'locating'"
                    x-bind:aria-busy="pinCapture.status === 'locating' ? 'true' : 'false'"
                >
                    <x-heroicon-o-map-pin class="appt-location-pin__icon" x-show="pinCapture.status !== 'locating'" aria-hidden="true" />
                    <x-heroicon-o-arrow-path class="appt-location-pin__icon appt-location-pin__icon--spin" x-show="pinCapture.status === 'locating'" x-cloak aria-hidden="true" />
                    <span x-text="pinCapture.status === 'locating' ? 'Getting your location…' : 'Use my current location'">Use my current location</span>
                </button>

                <div
                    class="appt-location-pin__card appt-location-pin__card--confirm"
                    role="group"
                    aria-label="Check the captured pin"
                    x-show="pinCapture.status === 'confirm'"
                    x-cloak
                >
                    <div class="appt-location-pin__card-main">
                        <x-heroicon-o-exclamation-triangle class="appt-location-pin__icon appt-location-pin__icon--warn" aria-hidden="true" />
                        <div class="appt-location-pin__card-text">
                            <strong>Check it lands on your clinic</strong>
                            <span class="appt-location-pin__coords" x-text="pinLabel(pinCapture.latitude, pinCapture.longitude) + (pinCapture.accuracy ? ' · ±' + pinCapture.accuracy + ' m' : '')"></span>
                        </div>
                    </div>
                    <div class="appt-location-pin__actions">
                        <button type="button" class="appt-location-pin__btn" x-on:click="acceptCapturedPin()">
                            <x-heroicon-m-check class="appt-location-pin__icon" aria-hidden="true" />
                            Use pin
                        </button>
                        <a
                            class="appt-location-pin__icon-btn"
                            target="_blank"
                            rel="noopener noreferrer"
                            title="Preview in Google Maps"
                            aria-label="Preview in Google Maps"
                            x-bind:href="pinMapsUrl(pinCapture.latitude, pinCapture.longitude)"
                        ><x-heroicon-o-arrow-top-right-on-square aria-hidden="true" /></a>
                        <button type="button" class="appt-location-pin__icon-btn" title="Try again" aria-label="Try again" x-on:click="captureCurrentLocation()">
                            <x-heroicon-o-arrow-path aria-hidden="true" />
                        </button>
                        <button type="button" class="appt-location-pin__icon-btn" title="Discard" aria-label="Discard" x-on:click="resetPinCapture()">
                            <x-heroicon-o-x-mark aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <div
                    class="appt-location-pin__card"
                    x-show="draftHasPin() && pinCapture.status !== 'confirm'"
                    x-cloak
                >
                    <div class="appt-location-pin__card-main">
                        <x-heroicon-s-check-circle class="appt-location-pin__icon appt-location-pin__icon--ok" aria-hidden="true" />
                        <div class="appt-location-pin__card-text">
                            <strong>Pin set</strong>
                            <a
                                class="appt-location-pin__coords appt-location-pin__coords--link"
                                target="_blank"
                                rel="noopener noreferrer"
                                title="Preview in Google Maps"
                                x-bind:href="pinMapsUrl(locationDraft.latitude, locationDraft.longitude)"
                            >
                                <span x-text="pinLabel(locationDraft.latitude, locationDraft.longitude)"></span>
                                <x-heroicon-m-arrow-top-right-on-square class="appt-location-pin__icon appt-location-pin__icon--xs" aria-hidden="true" />
                            </a>
                        </div>
                    </div>
                    <div class="appt-location-pin__actions">
                        <button
                            type="button"
                            class="appt-location-pin__text-btn"
                            x-on:click="captureCurrentLocation()"
                            x-bind:disabled="pinCapture.status === 'locating'"
                        >
                            <x-heroicon-o-arrow-path class="appt-location-pin__icon" x-bind:class="pinCapture.status === 'locating' && 'appt-location-pin__icon--spin'" aria-hidden="true" />
                            <span x-text="pinCapture.status === 'locating' ? 'Locating…' : 'Change'">Change</span>
                        </button>
                        <button type="button" class="appt-location-pin__icon-btn appt-location-pin__icon-btn--danger" title="Remove pin" aria-label="Remove pin" x-on:click="removeDraftPin()">
                            <x-heroicon-o-trash aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <p
                    class="appt-location-pin__notice"
                    role="status"
                    x-show="pinCapture.status === 'failed'"
                    x-cloak
                >
                    <x-heroicon-m-exclamation-triangle class="appt-location-pin__icon appt-location-pin__icon--xs" aria-hidden="true" />
                    <span x-text="pinCaptureFailureMessage()"></span>
                </p>
            </div>

            <div class="appt-location-pin__or" aria-hidden="true"><span>or</span></div>

            <div class="appt-location-pin__route">
                <label for="appointment-location-maps-url" class="tm-label">Google Maps link</label>
                <div class="appt-location-pin__input-wrap">
                    <x-heroicon-o-link class="appt-location-pin__input-icon" aria-hidden="true" />
                    <input
                        id="appointment-location-maps-url"
                        type="url"
                        class="tm-input appt-location-pin__input"
                        maxlength="2048"
                        placeholder="https://maps.app.goo.gl/..."
                        x-model="locationDraft.maps_url"
                        x-on:input="$nextTick(() => onMapsUrlInput())"
                    />
                </div>
                <p class="appt-location-pin__link-status" role="status" x-show="linkPin.status === 'resolving'" x-cloak>
                    <x-heroicon-o-arrow-path class="appt-location-pin__icon appt-location-pin__icon--xs appt-location-pin__icon--spin" aria-hidden="true" />
                    Reading the pin from this link…
                </p>
                <p class="appt-location-pin__notice" role="status" x-show="linkPin.status === 'failed'" x-cloak>
                    <x-heroicon-m-exclamation-triangle class="appt-location-pin__icon appt-location-pin__icon--xs" aria-hidden="true" />
                    <span>No pin found in this link. Patients still get the link.</span>
                </p>
            </div>
        </div>
    </section>

    <label class="appt-location-default-toggle">
        <input type="checkbox" x-model="locationDraft.is_default">
        <span>
            <strong>Make this the default clinic location</strong>
            <em>
                @if($appointmentRemindersEnabled)
                    Used first for new clinic appointments and previews.
                @else
                    Used first for new clinic appointments.
                @endif
            </em>
        </span>
    </label>
</div>
