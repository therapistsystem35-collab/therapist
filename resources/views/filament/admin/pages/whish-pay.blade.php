@php
    $config = $this->configSummary;
    $selected = $this->selectedIntent;
    $recent = $this->recentIntents;
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/whish-pay.css') }}" rel="stylesheet">
    @endpush

    <div class="whish-pay-page">
        <x-ui.admin-page-header
            title="Whish Pay"
            subtitle="Live $1 test checkout and failure follow-up for Whish integration."
        />

        @if (filled($panelMessage))
            <div
                class="whish-pay-page__flash whish-pay-page__flash--{{ $panelMessageType }}"
                role="{{ $panelMessageType === 'error' ? 'alert' : 'status' }}"
            >
                {{ $panelMessage }}
            </div>
        @endif

        <section class="whish-pay-page__config" aria-label="Whish configuration">
            <h2 class="whish-pay-page__section-title">Configuration</h2>
            <dl class="whish-pay-page__dl">
                <div>
                    <dt>Enabled</dt>
                    <dd>{{ $config['enabled'] ? 'yes' : 'no' }}</dd>
                </div>
                <div>
                    <dt>Credentials ready</dt>
                    <dd>{{ $config['configured'] ? 'yes' : 'no' }}</dd>
                </div>
                <div>
                    <dt>API base</dt>
                    <dd><code>{{ $config['base_url'] }}</code></dd>
                </div>
                <div>
                    <dt>websiteUrl</dt>
                    <dd><code>{{ $config['website_url'] }}</code></dd>
                </div>
                <div>
                    <dt>Public callback base</dt>
                    <dd><code>{{ $config['public_base_url'] }}</code></dd>
                </div>
                <div>
                    <dt>Currency</dt>
                    <dd>{{ $config['currency'] }}</dd>
                </div>
                <div class="whish-pay-page__dl-full">
                    <dt>Example success callback</dt>
                    <dd><code>{{ $config['success_callback_example'] }}</code></dd>
                </div>
            </dl>
            <p class="whish-pay-page__hint">
                Secret is never shown here. For local tests, set <code>WHISH_PUBLIC_BASE_URL</code> to a public HTTPS tunnel — Whish rejects localhost callbacks.
            </p>
        </section>

        <section class="whish-pay-page__actions" aria-label="Test payment">
            <button
                type="button"
                class="pcd-btn pcd-btn--primary"
                wire:click="payOneDollarTest"
                wire:loading.attr="disabled"
            >
                <span wire:loading.remove wire:target="payOneDollarTest">Pay $1 (test)</span>
                <span wire:loading wire:target="payOneDollarTest">Starting Whish…</span>
            </button>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary"
                wire:click="refreshSelectedStatus"
                wire:loading.attr="disabled"
                @if ($selected === null) disabled @endif
            >
                <span wire:loading.remove wire:target="refreshSelectedStatus">Check status</span>
                <span wire:loading wire:target="refreshSelectedStatus">Checking…</span>
            </button>
        </section>

        <div class="whish-pay-page__grid">
            <section class="whish-pay-page__list" aria-label="Recent Whish intents">
                <h2 class="whish-pay-page__section-title">Recent intents</h2>
                @forelse ($recent as $intent)
                    <button
                        type="button"
                        class="whish-pay-page__intent{{ $selectedExternalId === $intent->external_id ? ' is-active' : '' }}"
                        wire:click="selectIntent(@js($intent->external_id))"
                    >
                        <span class="whish-pay-page__intent-id">{{ $intent->external_id }}</span>
                        <span class="whish-pay-page__intent-meta">
                            {{ $intent->purpose->value }} · ${{ number_format((float) $intent->amount, 2) }} · {{ $intent->status->value }}
                        </span>
                        @if (filled($intent->last_error))
                            <span class="whish-pay-page__intent-error">{{ \Illuminate\Support\Str::limit($intent->last_error, 120) }}</span>
                        @endif
                    </button>
                @empty
                    <x-ui.empty-state
                        title="No Whish intents yet"
                        description="Start with Pay $1 to create the first intent."
                        icon="banknotes"
                        size="compact"
                    />
                @endforelse
            </section>

            <section class="whish-pay-page__detail" aria-label="Intent detail">
                <h2 class="whish-pay-page__section-title">Follow-up detail</h2>
                @if ($selected === null)
                    <x-ui.empty-state
                        title="Select an intent"
                        description="Choose an intent to inspect errors and the event log."
                        icon="inbox"
                        size="compact"
                    />
                @else
                    <dl class="whish-pay-page__dl">
                        <div>
                            <dt>externalId</dt>
                            <dd><code>{{ $selected->external_id }}</code></dd>
                        </div>
                        <div>
                            <dt>Status</dt>
                            <dd>{{ $selected->status->value }}</dd>
                        </div>
                        <div>
                            <dt>Purpose</dt>
                            <dd>{{ $selected->purpose->value }}</dd>
                        </div>
                        <div>
                            <dt>Amount</dt>
                            <dd>${{ number_format((float) $selected->amount, 2) }} {{ $selected->currency }}</dd>
                        </div>
                        <div class="whish-pay-page__dl-full">
                            <dt>Collect URL</dt>
                            <dd>
                                @if (filled($selected->collect_url))
                                    <a href="{{ $selected->collect_url }}" target="_blank" rel="noopener noreferrer">Open payment link</a>
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                        <div class="whish-pay-page__dl-full">
                            <dt>Last error</dt>
                            <dd class="{{ filled($selected->last_error) ? 'whish-pay-page__error-text' : '' }}">
                                {{ $selected->last_error ?: '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt>Payer phone</dt>
                            <dd>{{ $selected->payer_phone ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt>Payment / Subscription</dt>
                            <dd>
                                payment #{{ $selected->payment_id ?: '—' }}
                                ·
                                subscription #{{ $selected->subscription_id ?: '—' }}
                            </dd>
                        </div>
                    </dl>

                    <h3 class="whish-pay-page__subheading">Event log</h3>
                    <ol class="whish-pay-page__events">
                        @forelse (array_reverse($selected->event_log ?? []) as $event)
                            <li>
                                <span class="whish-pay-page__event-at">{{ $event['at'] ?? '' }}</span>
                                <strong>{{ $event['type'] ?? 'event' }}</strong>
                                @if (! empty($event['payload']))
                                    <pre>{{ json_encode($event['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                @endif
                            </li>
                        @empty
                            <li>No events recorded.</li>
                        @endforelse
                    </ol>

                    <h3 class="whish-pay-page__subheading">Last provider response</h3>
                    <pre class="whish-pay-page__raw">{{ json_encode($selected->provider_response ?? new \stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                @endif
            </section>
        </div>
    </div>
</x-filament::page>
