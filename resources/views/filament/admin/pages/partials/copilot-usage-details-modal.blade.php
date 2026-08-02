<x-form-modal
    title="Copilot turn details"
    subtitle="Full prompt, response, and token usage for this chat turn."
    alpine-show="detailsModalOpen"
    alpine-close-method="closeDetailsModal"
    wire-reset-method="resetDetailsForm"
    dialog-id="copilot-usage-details"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded copilot-usage-page__details-modal"
>
    <div class="copilot-usage-page__details" wire:ignore.self x-show="viewingDraft !== null">
        <div class="copilot-usage-page__details-body">
            <div class="copilot-usage-page__details-summary">
                <div class="copilot-usage-page__details-summary-main">
                    <p class="copilot-usage-page__details-name">
                        Turn #<span x-text="viewingDraft?.id ?? ''"></span>
                    </p>
                    <span class="copilot-usage-page__badge">
                        Therapist <span x-text="viewingDraft?.therapist_id ?? ''"></span>
                    </span>
                </div>
                <p class="copilot-usage-page__details-submitted">
                    <span>Created</span>
                    <time x-bind:datetime="viewingDraft?.created_at_iso || ''" x-text="viewingDraft?.created_at || ''"></time>
                </p>
            </div>

            <section class="copilot-usage-page__details-section" aria-label="Session">
                <h3 class="copilot-usage-page__details-section-title">Session</h3>
                <dl class="copilot-usage-page__details-stack">
                    <div class="copilot-usage-page__details-field">
                        <dt>Chat session id</dt>
                        <dd class="copilot-usage-page__details-mono" x-text="viewingDraft?.chat_session_id || '—'"></dd>
                    </div>
                </dl>
            </section>

            <section class="copilot-usage-page__details-section" aria-label="Usage metrics">
                <h3 class="copilot-usage-page__details-section-title">Usage</h3>
                <dl class="copilot-usage-page__details-grid">
                    <div class="copilot-usage-page__details-field">
                        <dt>Prompt tokens</dt>
                        <dd x-text="formatNumber(viewingDraft?.prompt_tokens)"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Response tokens</dt>
                        <dd x-text="formatNumber(viewingDraft?.response_tokens)"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Total tokens</dt>
                        <dd x-text="formatNumber(viewingDraft?.total_tokens)"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Duration</dt>
                        <dd><span x-text="formatNumber(viewingDraft?.duration_ms)"></span> ms</dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Tool domain</dt>
                        <dd x-text="viewingDraft?.tool_domain || '—'"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Tool profile</dt>
                        <dd x-text="viewingDraft?.tool_profile || '—'"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Tools loaded</dt>
                        <dd x-text="formatNumber(viewingDraft?.tools_loaded)"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>LLM calls</dt>
                        <dd x-text="formatNumber(viewingDraft?.llm_calls)"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Schema tokens (est.)</dt>
                        <dd x-text="formatNumber(viewingDraft?.tool_schema_tokens)"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Result tokens (est.)</dt>
                        <dd x-text="formatNumber(viewingDraft?.tool_result_tokens)"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Response strategy</dt>
                        <dd x-text="viewingDraft?.response_strategy || '—'"></dd>
                    </div>
                </dl>
            </section>

            <section class="copilot-usage-page__details-section" aria-label="Prompt and response">
                <h3 class="copilot-usage-page__details-section-title">Conversation</h3>
                <dl class="copilot-usage-page__details-stack">
                    <div class="copilot-usage-page__details-field">
                        <dt>Prompt</dt>
                        <dd class="copilot-usage-page__details-message" x-text="(viewingDraft?.prompt || '') !== '' ? viewingDraft.prompt : '—'"></dd>
                    </div>
                    <div class="copilot-usage-page__details-field">
                        <dt>Response</dt>
                        <dd class="copilot-usage-page__details-message" x-text="(viewingDraft?.response || '') !== '' ? viewingDraft.response : '—'"></dd>
                    </div>
                </dl>
            </section>
        </div>

        <div class="tm-footer copilot-usage-page__details-footer">
            <div class="copilot-usage-page__details-footer-actions">
                <button type="button" class="tm-btn tm-btn--primary" x-on:click="closeDetailsModal()">Close</button>
            </div>
        </div>
    </div>
</x-form-modal>
