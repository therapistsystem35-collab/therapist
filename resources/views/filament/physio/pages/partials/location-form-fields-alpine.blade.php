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
                placeholder="+961 70 123 456"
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
                placeholder="Street, building, floor, city"
                x-model="locationDraft.address"
            ></textarea>
        </div>
    </div>

    <section class="appt-location-pin" aria-labelledby="appointment-location-pin-title">
        <header class="appt-location-pin__header">
            <h3 id="appointment-location-pin-title" class="appt-location-pin__title">Map pin</h3>
            <p class="appt-location-pin__intro">Helps patients find you. Optional.</p>
        </header>

        <div class="appt-location-pin__routes">
            <div class="appt-location-pin__route">
                <span class="tm-label" id="appointment-location-pin-capture-label">
                    Use where you are now
                    <span class="tm-hint">Best when you are at the clinic. Enough on its own.</span>
                </span>

                <button
                    type="button"
                    class="tm-btn tm-btn--cancel appt-location-pin__capture"
                    aria-describedby="appointment-location-pin-capture-label"
                    x-on:click="captureCurrentLocation()"
                    x-bind:disabled="pinCapture.status === 'locating'"
                    x-bind:aria-busy="pinCapture.status === 'locating' ? 'true' : 'false'"
                >
                    <span x-show="pinCapture.status !== 'locating'">Use my current location</span>
                    <span x-show="pinCapture.status === 'locating'" x-cloak>Getting your location…</span>
                </button>

                <p
                    class="appt-location-pin__notice"
                    role="status"
                    x-show="pinCapture.status === 'failed'"
                    x-cloak
                    x-text="pinCaptureFailureMessage()"
                ></p>
            </div>

            <div class="appt-location-pin__route">
                <label for="appointment-location-maps-url" class="tm-label">
                    Google Maps link
                    <span class="tm-hint">Paste your clinic's Google Maps link. Enough on its own.</span>
                </label>
                <input
                    id="appointment-location-maps-url"
                    type="url"
                    class="tm-input"
                    maxlength="2048"
                    placeholder="https://maps.app.goo.gl/..."
                    x-model="locationDraft.maps_url"
                />
                <p class="appt-location-pin__precedence">If both are filled, the link is what patients receive.</p>
            </div>
        </div>

        <div
            class="appt-location-pin__confirm"
            role="group"
            aria-labelledby="appointment-location-pin-confirm-title"
            x-show="pinCapture.status === 'confirm'"
            x-cloak
        >
            <p id="appointment-location-pin-confirm-title" class="appt-location-pin__confirm-title">Check this pin before you use it</p>
            <p class="appt-location-pin__confirm-body">
                Indoor GPS can be off by a building or two. Open it in Maps and make sure it lands on your clinic.
            </p>
            <p class="appt-location-pin__coords">
                <span x-text="pinCapture.latitude + ', ' + pinCapture.longitude"></span>
                <template x-if="pinCapture.accuracy">
                    <span class="appt-location-pin__accuracy" x-text="'Accurate to about ' + pinCapture.accuracy + ' m'"></span>
                </template>
            </p>
            <div class="appt-location-pin__actions">
                <a
                    class="appt-location-pin__preview"
                    target="_blank"
                    rel="noopener noreferrer"
                    x-bind:href="pinMapsUrl(pinCapture.latitude, pinCapture.longitude)"
                >Preview in Maps</a>
                <button type="button" class="tm-btn tm-btn--primary" x-on:click="acceptCapturedPin()">Use this pin</button>
                <button type="button" class="tm-btn tm-btn--cancel" x-on:click="captureCurrentLocation()">Try again</button>
                <button type="button" class="tm-btn tm-btn--cancel" x-on:click="resetPinCapture()">Discard</button>
            </div>
        </div>

        <div
            class="appt-location-pin__saved"
            x-show="draftHasPin() && pinCapture.status !== 'confirm'"
            x-cloak
        >
            <p class="appt-location-pin__coords">
                <span>Pin set:</span>
                <span x-text="locationDraft.latitude + ', ' + locationDraft.longitude"></span>
            </p>
            <div class="appt-location-pin__actions">
                <a
                    class="appt-location-pin__preview"
                    target="_blank"
                    rel="noopener noreferrer"
                    x-bind:href="pinMapsUrl(locationDraft.latitude, locationDraft.longitude)"
                >Preview in Maps</a>
                <button type="button" class="tm-btn tm-btn--cancel" x-on:click="removeDraftPin()">Remove pin</button>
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
