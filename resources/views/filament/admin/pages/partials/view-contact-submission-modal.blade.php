<x-form-modal
    title="Contact submission details"
    subtitle="Full information received through the public contact form."
    alpine-show="detailsModalOpen"
    alpine-close-method="closeDetailsModal"
    dialog-id="contact-submission-details"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded contact-submissions-page__details-modal"
>
    @if ($showDetailsModal && $viewingSubmission !== [])
        <div class="contact-submissions-page__details" wire:key="contact-submission-details-{{ $viewingSubmission['id'] }}">
            <dl class="contact-submissions-page__details-grid">
                <div><dt>Name</dt><dd>{{ $viewingSubmission['name'] }}</dd></div>
                <div><dt>Email</dt><dd><a href="mailto:{{ $viewingSubmission['email'] }}">{{ $viewingSubmission['email'] }}</a></dd></div>
                <div><dt>Phone</dt><dd>{{ $viewingSubmission['phone'] }}</dd></div>
                <div><dt>Enquiry type</dt><dd>{{ $viewingSubmission['enquiry_type'] }}</dd></div>
                <div class="contact-submissions-page__details-full"><dt>Subject</dt><dd>{{ $viewingSubmission['subject'] }}</dd></div>
                <div class="contact-submissions-page__details-full"><dt>Message</dt><dd class="contact-submissions-page__details-message">{{ $viewingSubmission['message'] }}</dd></div>
                <div><dt>IP address</dt><dd>{{ $viewingSubmission['ip_address'] }}</dd></div>
                <div><dt>Submitted</dt><dd>{{ $viewingSubmission['submitted_at'] }}</dd></div>
                <div class="contact-submissions-page__details-full"><dt>User agent</dt><dd>{{ $viewingSubmission['user_agent'] }}</dd></div>
            </dl>

            <div class="tm-footer">
                <button type="button" class="tm-btn tm-btn--primary" x-on:click="closeDetailsModal()">Close</button>
            </div>
        </div>
    @endif
</x-form-modal>
