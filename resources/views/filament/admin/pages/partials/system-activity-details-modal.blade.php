<x-form-modal
    title="Activity details"
    subtitle="Readable summary plus technical audit data."
    alpine-show="detailsModalOpen"
    alpine-close-method="closeDetailsModal"
    dialog-id="system-activity-details"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded system-activity-page__details-modal"
>
    @if ($showDetailsModal && $viewingActivity !== [])
        <div class="system-activity-page__details" wire:key="system-activity-details-{{ $viewingActivity['id'] }}">
            <div class="system-activity-page__details-body">
                <section class="system-activity-page__details-section" aria-label="Activity summary">
                    <p class="system-activity-page__details-sentence">{{ $viewingActivity['description'] }}</p>
                    <div class="system-activity-page__details-meta-row">
                        <span class="system-activity-page__badge">{{ $viewingActivity['action_label'] }}</span>
                        <span>{{ $viewingActivity['timestamp'] }}</span>
                        @if ($viewingActivity['row_number'] !== null)
                            <span>Event #{{ $viewingActivity['row_number'] }}</span>
                        @endif
                    </div>
                </section>

                <section class="system-activity-page__details-section system-activity-page__details-section--technical" aria-label="Technical details">
                    <h3 class="system-activity-page__details-section-title">Technical details</h3>
                    <dl class="system-activity-page__details-grid">
                        <div class="system-activity-page__details-field">
                            <dt>Actor</dt>
                            <dd>{{ $viewingActivity['actor'] }}</dd>
                        </div>
                        <div class="system-activity-page__details-field">
                            <dt>Entity</dt>
                            <dd>
                                @if ($viewingActivity['entity_url'] !== null)
                                    <a class="system-activity-page__entity-link" href="{{ $viewingActivity['entity_url'] }}">
                                        {{ $viewingActivity['entity_label'] }}
                                    </a>
                                @else
                                    {{ $viewingActivity['entity_label'] }}
                                @endif
                            </dd>
                        </div>
                        <div class="system-activity-page__details-field">
                            <dt>Raw action</dt>
                            <dd><code>{{ $viewingActivity['action'] }}</code></dd>
                        </div>
                        <div class="system-activity-page__details-field">
                            <dt>Raw entity</dt>
                            <dd><code>{{ $viewingActivity['entity_type'] }}</code></dd>
                        </div>
                        <div class="system-activity-page__details-field">
                            <dt>Entity ID</dt>
                            <dd>{{ $viewingActivity['entity_id'] }}</dd>
                        </div>
                    </dl>

                    @if ($viewingActivity['old_values'] !== '-')
                        <details class="system-activity-page__json">
                            <summary>Previous values: {{ $viewingActivity['old_values_summary'] }}</summary>
                            <pre>{{ $viewingActivity['old_values'] }}</pre>
                        </details>
                    @endif

                    @if ($viewingActivity['new_values'] !== '-')
                        <details class="system-activity-page__json">
                            <summary>New values: {{ $viewingActivity['new_values_summary'] }}</summary>
                            <pre>{{ $viewingActivity['new_values'] }}</pre>
                        </details>
                    @endif
                </section>
            </div>

            <div class="tm-footer system-activity-page__details-footer">
                <button type="button" class="tm-btn tm-btn--primary" x-on:click="closeDetailsModal()">Close</button>
            </div>
        </div>
    @endif
</x-form-modal>
