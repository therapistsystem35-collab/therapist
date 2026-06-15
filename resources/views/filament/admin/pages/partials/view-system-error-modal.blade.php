<x-form-modal
    title="Error details"
    subtitle="Full exception message and stack trace for this record."
    alpine-show="viewOpen"
    alpine-close-method="closeViewErrorModal"
    dialog-id="system-error-view"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded"
>
    <div class="errors-page__view-body" x-show="viewingError" x-cloak>
        <div class="errors-page__view-meta">
            <div class="errors-page__view-field">
                <span class="errors-page__view-label">Date / time</span>
                <span class="errors-page__view-value" x-text="viewingError?.datetime_full ?? '—'"></span>
            </div>
            <div class="errors-page__view-field">
                <span class="errors-page__view-label">URL</span>
                <span class="errors-page__view-value errors-page__view-value--break" x-text="viewingError?.url ?? '—'"></span>
            </div>
            <div class="errors-page__view-field">
                <span class="errors-page__view-label">User</span>
                <span class="errors-page__view-value" x-text="viewingError?.user ?? '—'"></span>
            </div>
        </div>

        <div class="errors-page__view-stack-wrap">
            <span class="errors-page__view-label">Message &amp; stack trace</span>
            <pre class="errors-page__view-stack" x-text="viewingError?.message_stack_trace ?? '—'"></pre>
        </div>
    </div>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-on:click="closeViewErrorModal()"
        >
            Close
        </button>
    </div>
</x-form-modal>
