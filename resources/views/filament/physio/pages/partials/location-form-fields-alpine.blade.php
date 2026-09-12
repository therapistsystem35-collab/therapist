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

        <div class="tm-field tm-field--full">
            <label for="appointment-location-maps-url" class="tm-label">
                Google Maps link
                <span class="tm-hint">Paste a maps.google.com URL</span>
            </label>
            <input
                id="appointment-location-maps-url"
                type="url"
                class="tm-input"
                maxlength="2048"
                placeholder="https://maps.google.com/..."
                x-model="locationDraft.maps_url"
            />
        </div>
    </div>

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
