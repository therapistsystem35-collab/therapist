<x-form-modal
    title="Copilot turn details"
    subtitle="Full prompt, response, and token usage for this chat turn."
    alpine-show="detailsModalOpen"
    alpine-close-method="closeDetailsModal"
    dialog-id="copilot-usage-details"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded copilot-usage-page__details-modal"
>
    @if ($showDetailsModal && $viewingLog !== [])
        <div class="copilot-usage-page__details" wire:key="copilot-usage-details-{{ $viewingLog['id'] }}">
            <div class="copilot-usage-page__details-body">
                <div class="copilot-usage-page__details-summary">
                    <div class="copilot-usage-page__details-summary-main">
                        <p class="copilot-usage-page__details-name">Turn #{{ $viewingLog['id'] }}</p>
                        <span class="copilot-usage-page__badge">Therapist {{ $viewingLog['therapist_id'] }}</span>
                    </div>
                    <p class="copilot-usage-page__details-submitted">
                        <span>Created</span>
                        <time datetime="{{ $viewingLog['created_at_iso'] }}">{{ $viewingLog['created_at'] }}</time>
                    </p>
                </div>

                <section class="copilot-usage-page__details-section" aria-label="Session">
                    <h3 class="copilot-usage-page__details-section-title">Session</h3>
                    <dl class="copilot-usage-page__details-stack">
                        <div class="copilot-usage-page__details-field">
                            <dt>Chat session id</dt>
                            <dd class="copilot-usage-page__details-mono">{{ $viewingLog['chat_session_id'] }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="copilot-usage-page__details-section" aria-label="Usage metrics">
                    <h3 class="copilot-usage-page__details-section-title">Usage</h3>
                    <dl class="copilot-usage-page__details-grid">
                        <div class="copilot-usage-page__details-field">
                            <dt>Prompt tokens</dt>
                            <dd>{{ number_format((int) $viewingLog['prompt_tokens']) }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Response tokens</dt>
                            <dd>{{ number_format((int) $viewingLog['response_tokens']) }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Total tokens</dt>
                            <dd>{{ number_format((int) $viewingLog['total_tokens']) }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Duration</dt>
                            <dd>{{ number_format((int) $viewingLog['duration_ms']) }} ms</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Tool domain</dt>
                            <dd>{{ $viewingLog['tool_domain'] ?? '—' }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Tool profile</dt>
                            <dd>{{ $viewingLog['tool_profile'] ?? '—' }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Tools loaded</dt>
                            <dd>{{ number_format((int) ($viewingLog['tools_loaded'] ?? 0)) }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>LLM calls</dt>
                            <dd>{{ number_format((int) ($viewingLog['llm_calls'] ?? 0)) }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Schema tokens (est.)</dt>
                            <dd>{{ number_format((int) ($viewingLog['tool_schema_tokens'] ?? 0)) }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Result tokens (est.)</dt>
                            <dd>{{ number_format((int) ($viewingLog['tool_result_tokens'] ?? 0)) }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Response strategy</dt>
                            <dd>{{ $viewingLog['response_strategy'] ?? '—' }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="copilot-usage-page__details-section" aria-label="Prompt and response">
                    <h3 class="copilot-usage-page__details-section-title">Conversation</h3>
                    <dl class="copilot-usage-page__details-stack">
                        <div class="copilot-usage-page__details-field">
                            <dt>Prompt</dt>
                            <dd class="copilot-usage-page__details-message">{{ $viewingLog['prompt'] !== '' ? $viewingLog['prompt'] : '—' }}</dd>
                        </div>
                        <div class="copilot-usage-page__details-field">
                            <dt>Response</dt>
                            <dd class="copilot-usage-page__details-message">{{ $viewingLog['response'] !== '' ? $viewingLog['response'] : '—' }}</dd>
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
    @endif
</x-form-modal>
