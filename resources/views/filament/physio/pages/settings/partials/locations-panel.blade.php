            <div class="tm-settings-card appt-settings-card tm-settings-card--compact">
                <header class="tm-settings-card__head appt-settings-head">
                    <div>
                        <h2 class="tm-settings-card__title">Clinic locations</h2>
                        @if($appointmentRemindersEnabled)
                            <x-ui.info-tip label="Where this appears">The default location's address, phone and map link are included in patient reminders.</x-ui.info-tip>
                        @endif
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
                                        @php
                                            $patientMapUrl = app(\App\Domains\Therapists\Interface\Support\IClinicLocationLinkResolver::class)->patientFacingUrl($location);
                                            $addressText = trim((string) ($location->address ?? ''));
                                            $phoneText = trim((string) ($location->phone ?? ''));
                                        @endphp
                                        <dl class="appt-location-meta">
                                            <div>
                                                <dt>Address</dt>
                                                <dd @class(['is-unset' => $addressText === ''])>{{ $addressText !== '' ? $addressText : 'Not set' }}</dd>
                                            </div>
                                            <div>
                                                <dt>Phone</dt>
                                                <dd @class(['is-unset' => $phoneText === ''])>{{ $phoneText !== '' ? app(\App\Domains\Patients\Support\PhoneDisplayFormatter::class)->format($phoneText) : 'Not set' }}</dd>
                                            </div>
                                            @if($patientMapUrl !== null)
                                                <div>
                                                    <dt>Map</dt>
                                                    <dd>
                                                        <a
                                                            class="appt-location-maplink"
                                                            href="{{ $patientMapUrl }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                        >
                                                            <x-heroicon-o-map-pin class="appt-location-maplink__icon" aria-hidden="true" />
                                                            View on map
                                                        </a>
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
