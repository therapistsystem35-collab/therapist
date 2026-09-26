            <div class="tm-settings-card appt-settings-card tm-settings-card--compact">
                <header class="tm-settings-card__head appt-settings-head">
                    <div>
                        <h2 class="tm-settings-card__title">Clinic locations</h2>
                    </div>
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                        x-on:click="openCreateLocation()"
                    >
                        <span class="pcd-btn__label">Add location</span>
                    </button>
                </header>

                <div class="tm-settings-card__body">
                    @if($locations->isEmpty())
                        <x-ui.empty-state
                            title="No clinic locations yet"
                            icon="map-pin"
                        >
                            <x-slot:actions>
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary-blue pcd-btn--section-edit"
                                    x-on:click="openCreateLocation()"
                                >
                                    <span class="pcd-btn__label">Add location</span>
                                </button>
                            </x-slot:actions>
                        </x-ui.empty-state>
                    @else
                        <ul class="appt-location-list">
                            @foreach($locations as $location)
                                <li class="appt-location-row">
                                    <div class="appt-location-row__main">
                                        <div class="appt-location-row__titleline">
                                            <h3>{{ $location->name }}</h3>
                                            @if($location->is_default)
                                                <span class="appt-location-badge">Default</span>
                                            @endif
                                        </div>
                                        <dl class="appt-location-meta">
                                            @if($appointmentRemindersEnabled)
                                                <div>
                                                    <dt>Location name</dt>
                                                    <dd>{{ $location->name }}</dd>
                                                </div>
                                                <div>
                                                    <dt>Address in reminder</dt>
                                                    <dd>{{ $this->reminderLocationLineForUi($location) }}</dd>
                                                </div>
                                                <div>
                                                    <dt>Phone in reminder</dt>
                                                    <dd>{{ $this->reminderPhoneLineForUi($location) }}</dd>
                                                </div>
                                            @else
                                                <div>
                                                    <dt>Address</dt>
                                                    <dd>{{ $location->address ?: 'No address set' }}</dd>
                                                </div>
                                                <div>
                                                    <dt>Phone</dt>
                                                    <dd>{{ $location->phone ? app(\App\Domains\Patients\Support\PhoneDisplayFormatter::class)->format($location->phone) : 'No phone set' }}</dd>
                                                </div>
                                            @endif
                                            @php
                                                $patientMapUrl = app(\App\Domains\Therapists\Interface\Support\IClinicLocationLinkResolver::class)->patientFacingUrl($location);
                                            @endphp
                                            @if($patientMapUrl !== null)
                                                <div>
                                                    <dt>Maps</dt>
                                                    <dd>
                                                        <a
                                                            href="{{ $patientMapUrl }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                        >{{ filled($location->maps_url) ? 'Google Maps' : 'Map pin' }}</a>
                                                    </dd>
                                                </div>
                                            @endif
                                        </dl>
                                    </div>
                                    <div class="appt-location-row__actions">
                                        @unless($location->is_default)
                                            <button
                                                type="button"
                                                class="pcd-btn pcd-btn--secondary-blue pcd-btn--section-edit"
                                                wire:click="setDefaultLocation({{ $location->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="setDefaultLocation({{ $location->id }})"
                                            >
                                                <span class="pcd-btn__label">Set default</span>
                                            </button>
                                        @endunless
                                        <button
                                            type="button"
                                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                            x-on:click="openEditLocationById({{ (int) $location->id }})"
                                        >
                                            <span class="pcd-btn__label">Edit</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="pcd-btn pcd-btn--danger-outline pcd-btn--section-edit"
                                            x-on:click="requestLocationDelete({{ $location->id }}, @js($location->name))"
                                        >
                                            <span class="pcd-btn__label">Delete</span>
                                        </button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
