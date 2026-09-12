<x-form-modal
    title="Contact submission details"
    subtitle="Full information received through the public contact form."
    alpine-show="detailsModalOpen"
    alpine-close-method="closeDetailsModal"
    lock-when="contactDeleteSubmitting"
    dialog-id="contact-submission-details"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded contact-submissions-page__details-modal"
>
    @if ($showDetailsModal && $viewingSubmission !== [])
        <div class="contact-submissions-page__details" wire:key="contact-submission-details-{{ $viewingSubmission['id'] }}">
            <div class="contact-submissions-page__details-body">
                <div class="contact-submissions-page__details-summary">
                    <div class="contact-submissions-page__details-summary-main">
                        <p class="contact-submissions-page__details-name">{{ $viewingSubmission['name'] }}</p>
                        <span @class([
                            'contact-submissions-page__badge',
                            'contact-submissions-page__badge--' . ($viewingSubmission['enquiry_type_badge_variant'] ?? 'neutral'),
                        ])>{{ $viewingSubmission['enquiry_type'] }}</span>
                    </div>
                    <p class="contact-submissions-page__details-submitted">
                        <span>Submitted</span>
                        <time datetime="{{ $viewingSubmission['submitted_at'] }}">{{ $viewingSubmission['submitted_at'] }}</time>
                    </p>
                </div>

                <section class="contact-submissions-page__details-section" aria-label="Contact information">
                    <h3 class="contact-submissions-page__details-section-title">Contact</h3>
                    <dl class="contact-submissions-page__details-grid">
                        <div class="contact-submissions-page__details-field">
                            <dt>Email</dt>
                            <dd><a href="mailto:{{ $viewingSubmission['email'] }}">{{ $viewingSubmission['email'] }}</a></dd>
                        </div>
                        <div class="contact-submissions-page__details-field">
                            <dt>Phone</dt>
                            <dd>{{ $viewingSubmission['phone'] }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="contact-submissions-page__details-section" aria-label="Enquiry">
                    <h3 class="contact-submissions-page__details-section-title">Enquiry</h3>
                    <dl class="contact-submissions-page__details-stack">
                        <div class="contact-submissions-page__details-field">
                            <dt>Subject</dt>
                            <dd>{{ $viewingSubmission['subject'] }}</dd>
                        </div>
                        <div class="contact-submissions-page__details-field">
                            <dt>Message</dt>
                            <dd class="contact-submissions-page__details-message">{{ $viewingSubmission['message'] }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="contact-submissions-page__details-section contact-submissions-page__details-section--technical" aria-label="Technical details">
                    <h3 class="contact-submissions-page__details-section-title contact-submissions-page__details-section-title--technical">Technical details</h3>
                    <dl class="contact-submissions-page__details-grid contact-submissions-page__details-grid--metadata">
                        <div class="contact-submissions-page__details-field">
                            <dt>IP address</dt>
                            <dd class="contact-submissions-page__details-mono">{{ $viewingSubmission['ip_address'] }}</dd>
                        </div>
                        <div class="contact-submissions-page__details-field contact-submissions-page__details-field--full">
                            <dt>User agent</dt>
                            <dd class="contact-submissions-page__details-mono">{{ $viewingSubmission['user_agent'] }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <div class="tm-footer contact-submissions-page__details-footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--danger"
                    x-bind:disabled="contactDeleteSubmitting"
                    x-on:click="
                        if (contactDeleteSubmitting) return;
                        if (! confirm('Delete this contact submission permanently?')) return;
                        contactDeleteSubmitting = true;
                        $wire.deleteSubmission().finally(() => { contactDeleteSubmitting = false; });
                    "
                >
                    <x-loading.busy-button
                        alpine-busy="contactDeleteSubmitting"
                        idle-label="Delete submission"
                        busy-label="Deleting…"
                    />
                </button>
                <div class="contact-submissions-page__details-footer-actions">
                    <button
                        type="button"
                        class="tm-btn tm-btn--primary"
                        x-bind:disabled="contactDeleteSubmitting"
                        x-on:click="closeDetailsModal()"
                    >Close</button>
                </div>
            </div>
        </div>
    @endif
</x-form-modal>
