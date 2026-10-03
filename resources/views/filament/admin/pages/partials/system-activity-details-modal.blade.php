<x-form-modal
    title="Activity details"
    subtitle="A plain-language summary of this event."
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
                    <span class="system-activity-page__event-icon" x-bind:class="'system-activity-page__badge--' + (viewingActivity?.category ?? 'neutral')" aria-hidden="true">
                        <x-filament::icon icon="heroicon-o-clipboard-document-list" />
                    </span>
                    <div class="system-activity-page__event-content">
                        <span class="system-activity-page__activity" x-text="viewingActivity?.description ?? ''"></span>
                        <span class="system-activity-page__badge" x-bind:class="'system-activity-page__badge--' + (viewingActivity?.category ?? 'neutral')" x-text="viewingActivity?.action_label ?? ''"></span>
                    </div>
                </div>
                <div class="system-activity-page__details-meta-row">
                    <span x-text="viewingActivity?.timestamp ?? ''"></span>
                </div>
            </section>

            <section class="system-activity-page__details-section" aria-label="Summary">
                <h3 class="system-activity-page__details-section-title">Summary</h3>
                <dl class="system-activity-page__details-grid">
                    <div class="system-activity-page__details-field">
                        <dt>Who</dt>
                        <dd><span x-text="viewingActivity?.actor ?? ''"></span> <span class="system-activity-page__metadata" x-text="viewingActivity?.actor_role ?? ''"></span></dd>
                    </div>
                    <div class="system-activity-page__details-field">
                        <dt>About</dt>
                        <dd>
                            <template x-if="viewingActivity?.entity_url">
                                <a class="system-activity-page__entity-link" x-bind:href="viewingActivity.entity_url">
                                    <span x-text="viewingActivity?.about ?? ''"></span>
                                    <x-filament::icon icon="heroicon-o-arrow-up-right" aria-hidden="true" />
                                </a>
                            </template>
                            <template x-if="!viewingActivity?.entity_url"><span x-text="viewingActivity?.about ?? ''"></span></template>
                        </dd>
                    </div>
                    <template x-for="detail in (viewingActivity?.details ?? [])" x-bind:key="detail.label">
                        <div class="system-activity-page__details-field">
                            <dt x-text="detail.label"></dt>
                            <dd x-text="detail.value"></dd>
                        </div>
                    </template>
                </dl>
            </section>

            <section class="system-activity-page__details-section" x-show="viewingActivity?.changes && viewingActivity.changes.length > 0" aria-label="Changes">
                <h3 class="system-activity-page__details-section-title">Changes</h3>
                <div class="system-activity-page__diff-wrap" role="region" aria-label="Before and after values" tabindex="0">
                    <table class="system-activity-page__diff">
                        <thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
                        <tbody>
                            <template x-for="change in (viewingActivity?.changes ?? [])" x-bind:key="change.label">
                                <tr><th scope="row" x-text="change.label"></th><td x-text="change.before"></td><td x-text="change.after"></td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>

            <details class="system-activity-page__details-section system-activity-page__details-section--technical">
                <summary class="system-activity-page__details-section-title">Developer details</summary>
                <dl class="system-activity-page__details-grid">
                    <div class="system-activity-page__details-field"><dt>Raw action</dt><dd><code x-text="viewingActivity?.action ?? ''"></code></dd></div>
                    <div class="system-activity-page__details-field"><dt>Raw entity</dt><dd><code x-text="viewingActivity?.entity_type ?? ''"></code></dd></div>
                    <div class="system-activity-page__details-field"><dt>Entity ID</dt><dd x-text="viewingActivity?.entity_id ?? ''"></dd></div>
                </dl>
            </details>
        </div>

        <div class="tm-footer system-activity-page__details-footer">
            <button type="button" class="tm-btn tm-btn--primary" x-on:click="closeDetailsModal()">Close</button>
        </div>
    </div>
</x-form-modal>
