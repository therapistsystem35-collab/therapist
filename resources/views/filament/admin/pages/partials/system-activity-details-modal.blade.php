<x-form-modal
    title="Activity details"
    subtitle="Review this event and compare its recorded values."
    alpine-show="detailsModalOpen"
    alpine-close-method="closeDetailsModal"
    dialog-id="system-activity-details"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded system-activity-page__details-modal"
>
    <div class="system-activity-page__details" x-show="viewingActivity" x-cloak wire:ignore.self>
        <div class="system-activity-page__details-body">
            <section class="system-activity-page__details-section" aria-label="Activity summary">
                <div class="system-activity-page__event">
                    <span
                        class="system-activity-page__event-icon"
                        x-bind:class="'system-activity-page__badge--' + (viewingActivity?.category ?? 'neutral')"
                        aria-hidden="true"
                    >
                        <x-filament::icon icon="heroicon-o-clipboard-document-list" />
                    </span>
                    <div class="system-activity-page__event-content">
                        <span class="system-activity-page__activity" x-text="viewingActivity?.description ?? ''"></span>
                        <span
                            class="system-activity-page__badge"
                            x-bind:class="'system-activity-page__badge--' + (viewingActivity?.category ?? 'neutral')"
                            x-text="viewingActivity?.action_label ?? ''"
                        ></span>
                    </div>
                </div>
                <div class="system-activity-page__details-meta-row">
                    <span x-text="viewingActivity?.timestamp ?? ''"></span>
                    <span
                        x-show="viewingActivity?.row_number !== null && viewingActivity?.row_number !== undefined"
                        x-text="'Event #' + (viewingActivity?.row_number ?? '')"
                    ></span>
                </div>
            </section>

            <section class="system-activity-page__details-section system-activity-page__details-section--technical" aria-label="Technical details">
                <h3 class="system-activity-page__details-section-title">Technical details</h3>
                <dl class="system-activity-page__details-grid">
                    <div class="system-activity-page__details-field">
                        <dt>Actor</dt>
                        <dd x-text="viewingActivity?.actor ?? ''"></dd>
                    </div>
                    <div class="system-activity-page__details-field">
                        <dt>Entity</dt>
                        <dd>
                            <div class="system-activity-page__entity">
                                <template x-if="viewingActivity?.entity_url">
                                    <a
                                        class="system-activity-page__entity-link"
                                        x-bind:href="viewingActivity.entity_url"
                                    >
                                        <span x-text="viewingActivity?.entity_display_name ?? ''"></span>
                                        <x-filament::icon icon="heroicon-o-arrow-up-right" aria-hidden="true" />
                                    </a>
                                </template>
                                <template x-if="!viewingActivity?.entity_url">
                                    <span
                                        class="system-activity-page__entity-type"
                                        x-text="viewingActivity?.entity_display_name ?? ''"
                                    ></span>
                                </template>
                                <span
                                    class="system-activity-page__metadata"
                                    x-show="viewingActivity?.entity_id && viewingActivity.entity_id !== '-'"
                                    x-text="viewingActivity?.entity_label ?? ''"
                                ></span>
                            </div>
                        </dd>
                    </div>
                    <div class="system-activity-page__details-field">
                        <dt>Raw action</dt>
                        <dd><code x-text="viewingActivity?.action ?? ''"></code></dd>
                    </div>
                    <div class="system-activity-page__details-field">
                        <dt>Raw entity</dt>
                        <dd><code x-text="viewingActivity?.entity_type ?? ''"></code></dd>
                    </div>
                    <div class="system-activity-page__details-field">
                        <dt>Entity ID</dt>
                        <dd x-text="viewingActivity?.entity_id ?? ''"></dd>
                    </div>
                </dl>
            </section>

            <section class="system-activity-page__details-section" aria-label="Recorded values">
                <h3 class="system-activity-page__details-section-title">Recorded values</h3>
                <p
                    class="system-activity-page__metadata"
                    x-show="!viewingActivity?.diff_rows || viewingActivity.diff_rows.length === 0"
                >This event has no previous or new values recorded.</p>
                <div
                    class="system-activity-page__diff-wrap"
                    role="region"
                    aria-label="Previous and new values"
                    tabindex="0"
                    x-show="viewingActivity?.diff_rows && viewingActivity.diff_rows.length > 0"
                >
                    <table class="system-activity-page__diff">
                        <caption class="system-activity-page__sr-only">Audit values at the time of this event. Not recorded means the field is absent from that snapshot.</caption>
                        <thead>
                            <tr>
                                <th scope="col">Field</th>
                                <th scope="col">Previous value</th>
                                <th scope="col">New value</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="diffRow in (viewingActivity?.diff_rows ?? [])" x-bind:key="diffRow.field">
                                <tr x-bind:class="{ 'system-activity-page__diff-row--changed': diffRow.changed }">
                                    <th scope="row">
                                        <span x-text="diffRow.label"></span>
                                        <span
                                            class="system-activity-page__metadata"
                                            x-text="diffRow.changed ? 'Different snapshots' : 'Unchanged'"
                                        ></span>
                                    </th>
                                    <td><pre x-text="diffRow.previous"></pre></td>
                                    <td><pre x-text="diffRow.current"></pre></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="tm-footer system-activity-page__details-footer">
            <button type="button" class="tm-btn tm-btn--primary" x-on:click="closeDetailsModal()">Close</button>
        </div>
    </div>
</x-form-modal>
