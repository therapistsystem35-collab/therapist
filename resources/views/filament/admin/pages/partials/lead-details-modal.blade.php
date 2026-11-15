<x-form-modal
    title="Lead details"
    subtitle="Everything recorded for this lead."
    alpine-show="detailsModalOpen"
    alpine-close-method="closeDetailsModal"
    dialog-id="lead-details-modal"
>
    <div class="leads-page__details" x-show="viewingLead" x-cloak wire:ignore.self>
        <div class="leads-page__details-body">
            <section class="leads-page__detail-section" aria-label="Lead">
                <h3 class="leads-page__detail-title">Lead</h3>
                <dl class="leads-page__detail-grid">
                <div class="leads-page__detail-field">
                    <dt>Name</dt>
                    <dd><template x-if="viewingLead?.name"><span x-text="viewingLead?.name"></span></template><template x-if="!(viewingLead?.name)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Type</dt>
                    <dd><template x-if="viewingLead?.details?.type_label"><span x-text="viewingLead?.details?.type_label"></span></template><template x-if="!(viewingLead?.details?.type_label)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Status</dt>
                    <dd><template x-if="viewingLead?.details?.status_label"><span x-text="viewingLead?.details?.status_label"></span></template><template x-if="!(viewingLead?.details?.status_label)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Source</dt>
                    <dd><span x-text="viewingLead?.details?.source_label || 'Not specified'"></span></dd>
                </div>
                </dl>
            </section>
            <section class="leads-page__detail-section" aria-label="Contact">
                <h3 class="leads-page__detail-title">Contact</h3>
                <dl class="leads-page__detail-grid">
                <div class="leads-page__detail-field">
                    <dt>Phone</dt>
                    <dd><template x-if="viewingLead?.details?.phone_display"><span x-text="viewingLead?.details?.phone_display"></span></template><template x-if="!(viewingLead?.details?.phone_display)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>WhatsApp</dt>
                    <dd><template x-if="viewingLead?.details?.whatsapp_url"><a class="leads-page__detail-link" x-bind:href="viewingLead?.details?.whatsapp_url" target="_blank" rel="noopener noreferrer">Open WhatsApp chat</a></template><template x-if="!viewingLead?.details?.whatsapp_url"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Instagram</dt>
                    <dd><template x-if="viewingLead?.details?.instagram_url"><a class="leads-page__detail-link" x-bind:href="viewingLead?.details?.instagram_url" target="_blank" rel="noopener noreferrer" x-text="viewingLead?.instagram_handle"></a></template><template x-if="!(viewingLead?.details?.instagram_url) && (viewingLead?.instagram_handle)"><span x-text="viewingLead?.instagram_handle"></span></template><template x-if="!(viewingLead?.details?.instagram_url) && !(viewingLead?.instagram_handle)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Website</dt>
                    <dd><template x-if="viewingLead?.details?.website_url"><a class="leads-page__detail-link" x-bind:href="viewingLead?.details?.website_url" target="_blank" rel="noopener noreferrer" x-text="viewingLead?.website"></a></template><template x-if="!(viewingLead?.details?.website_url) && (viewingLead?.website)"><span x-text="viewingLead?.website"></span></template><template x-if="!(viewingLead?.details?.website_url) && !(viewingLead?.website)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                </dl>
            </section>
            <section class="leads-page__detail-section" aria-label="Location">
                <h3 class="leads-page__detail-title">Location</h3>
                <dl class="leads-page__detail-grid">
                <div class="leads-page__detail-field">
                    <dt>City</dt>
                    <dd><template x-if="viewingLead?.city"><span x-text="viewingLead?.city"></span></template><template x-if="!(viewingLead?.city)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Region</dt>
                    <dd><template x-if="viewingLead?.region"><span x-text="viewingLead?.region"></span></template><template x-if="!(viewingLead?.region)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                </dl>
            </section>
            <section class="leads-page__detail-section" aria-label="Pipeline">
                <h3 class="leads-page__detail-title">Pipeline</h3>
                <dl class="leads-page__detail-grid">
                <div class="leads-page__detail-field">
                    <dt>Follow-up date</dt>
                    <dd><template x-if="viewingLead?.details?.follow_up_display"><span><span x-text="viewingLead?.details?.follow_up_display"></span> <strong class="leads-page__overdue-note leads-page__overdue-note--inline" x-show="viewingLead?.details?.is_overdue">Overdue</strong></span></template><template x-if="!viewingLead?.details?.follow_up_display"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Last contacted</dt>
                    <dd><template x-if="viewingLead?.details?.last_contacted_display"><span x-text="viewingLead?.details?.last_contacted_display"></span></template><template x-if="!(viewingLead?.details?.last_contacted_display)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Found</dt>
                    <dd><template x-if="viewingLead?.details?.found_display"><span x-text="viewingLead?.details?.found_display"></span></template><template x-if="!(viewingLead?.details?.found_display)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Followers</dt>
                    <dd><template x-if="viewingLead?.details?.followers_display"><span x-text="viewingLead?.details?.followers_display"></span></template><template x-if="!(viewingLead?.details?.followers_display)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                </dl>
            </section>
            <section class="leads-page__detail-section" aria-label="Notes">
                <h3 class="leads-page__detail-title">Notes</h3>
                <dl class="leads-page__detail-grid">
                <div class="leads-page__detail-field leads-page__detail-field--full">
                    <dt>Notes</dt>
                    <dd><template x-if="viewingLead?.notes"><span class="leads-page__detail-notes" x-text="viewingLead?.notes"></span></template><template x-if="!(viewingLead?.notes)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                </dl>
            </section>
            <section class="leads-page__detail-section" aria-label="Record">
                <h3 class="leads-page__detail-title">Record</h3>
                <dl class="leads-page__detail-grid">
                <div class="leads-page__detail-field">
                    <dt>Import batch</dt>
                    <dd><template x-if="viewingLead?.details?.import_batch"><span x-text="viewingLead?.details?.import_batch"></span></template><template x-if="!(viewingLead?.details?.import_batch)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>External ID</dt>
                    <dd><template x-if="viewingLead?.details?.external_id"><span x-text="viewingLead?.details?.external_id"></span></template><template x-if="!(viewingLead?.details?.external_id)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Therapist account</dt>
                    <dd><template x-if="viewingLead?.details?.linked_account"><span x-text="viewingLead?.details?.linked_account"></span></template><template x-if="!(viewingLead?.details?.linked_account)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Created</dt>
                    <dd><template x-if="viewingLead?.details?.created_display"><span x-text="viewingLead?.details?.created_display"></span></template><template x-if="!(viewingLead?.details?.created_display)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                <div class="leads-page__detail-field">
                    <dt>Updated</dt>
                    <dd><template x-if="viewingLead?.details?.updated_display"><span x-text="viewingLead?.details?.updated_display"></span></template><template x-if="!(viewingLead?.details?.updated_display)"><span class="leads-page__muted">-</span></template></dd>
                </div>
                </dl>
            </section>
        </div>

        <div class="tm-footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeDetailsModal()">Close</button>
            <button type="button" class="tm-btn tm-btn--primary" x-on:click="editFromDetails()">Edit lead</button>
        </div>
    </div>
</x-form-modal>
