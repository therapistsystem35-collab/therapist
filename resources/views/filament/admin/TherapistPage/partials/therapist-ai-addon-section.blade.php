@if (config('ai-assistant.enabled'))
    @php
        $statusVariant = match ($aiAddonStatus) {
            'active' => 'success',
            'expired', 'cancelled' => 'danger',
            default => 'neutral',
        };
        $endsState = match (true) {
            $aiAddonStatus === 'none' => 'none',
            $aiAddonStatus === 'expired' => 'expired',
            default => 'active',
        };
    @endphp

    <article
        wire:key="therapist-ai-addon-{{ $addonTableVersion }}"
        class="therapist-details__section-card therapist-details__section-card--subscription"
        aria-labelledby="therapist-ai-addon-heading"
    >
        <div class="therapist-details__subscription-actions-head">
            <div>
                <h2 id="therapist-ai-addon-heading" class="therapist-details__section-title">
                    AI Assistant
                </h2>
                <p class="therapist-details__subscription-actions-hint">
                    Manage the optional AI chat widget add-on for this therapist.
                </p>
            </div>
            <div class="therapist-details__subscription-actions-buttons">
                @if ($aiAddonCanActivate)
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                        wire:click="activateAiAssistantAddon"
                        wire:loading.attr="disabled"
                        wire:target="activateAiAssistantAddon"
                    >
                        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label" wire:loading.remove wire:target="activateAiAssistantAddon">Activate</span>
                        <span class="pcd-btn__label" wire:loading wire:target="activateAiAssistantAddon">Activating…</span>
                    </button>
                @endif
                @if ($aiAddonCanCancel)
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit"
                        wire:click="cancelAiAssistantAddon"
                        wire:loading.attr="disabled"
                        wire:target="cancelAiAssistantAddon"
                    >
                        <x-physio.icon name="x-mark" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">Cancel</span>
                    </button>
                @endif
            </div>
        </div>

        <div class="therapist-details__sub-grid">
            <div class="therapist-details__kv">
                <p class="therapist-details__kv-label">Status</p>
                <p class="therapist-details__kv-value">
                    <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}">
                        {{ ucfirst($aiAddonStatus) }}
                    </span>
                </p>
            </div>

            <div class="therapist-details__kv">
                <p class="therapist-details__kv-label">Started</p>
                <p class="therapist-details__kv-value">{{ $aiAddonStartedAt !== '' ? $aiAddonStartedAt : '—' }}</p>
            </div>

            <div class="therapist-details__kv">
                <p class="therapist-details__kv-label">Auto-renew</p>
                <p class="therapist-details__kv-value">{{ $aiAddonAutoRenew ? 'On' : 'Off' }}</p>
            </div>
        </div>

        <article
            class="therapist-details__sub-end therapist-details__sub-end--in-card therapist-details__sub-end--{{ $endsState }}"
            aria-label="AI Assistant period end date"
        >
            <span class="therapist-details__sub-end-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <rect x="3" y="4.5" width="18" height="16" rx="2.5"/>
                    <path d="M3 9.5h18M8 2.5v4M16 2.5v4"/>
                    <path d="M12 12.75v3.25M12 16h2.4"/>
                </svg>
            </span>
            <div class="therapist-details__sub-end-body">
                <p class="therapist-details__sub-end-label">Current period ends</p>
                @if ($aiAddonPeriodEndsAt !== '')
                    <p class="therapist-details__sub-end-value">{{ $aiAddonPeriodEndsAt }}</p>
                    <p class="therapist-details__sub-end-sub">
                        @if ($aiAddonStartedAt !== '')
                            Started {{ $aiAddonStartedAt }}
                        @else
                            Active add-on period
                        @endif
                    </p>
                @else
                    <p class="therapist-details__sub-end-value">No active period</p>
                    <p class="therapist-details__sub-end-sub">Activate to start a one-month access window.</p>
                @endif
            </div>
        </article>

        @if ($aiAddonPayments !== [])
            <div class="therapist-details__subscriptions" style="margin-top: 1.5rem;">
                <div class="therapist-details__subscriptions-head">
                    <div>
                        <h3 class="therapist-details__section-title">Payment history</h3>
                        <p class="therapist-details__subscriptions-hint">
                            Bookkeeping records for this add-on. Mark pending rows paid when payment is received.
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-xs font-semibold uppercase tracking-widest text-gray-400">
                                <th class="px-3 py-2">Amount</th>
                                <th class="px-3 py-2">Status</th>
                                <th class="px-3 py-2">Paid at</th>
                                <th class="px-3 py-2">Notes</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($aiAddonPayments as $payment)
                                <tr class="border-b border-gray-100" wire:key="ai-addon-payment-{{ $payment['id'] }}">
                                    <td class="px-3 py-3 font-medium text-gray-900">{{ $payment['amount_label'] }}</td>
                                    <td class="px-3 py-3 text-gray-700">{{ $payment['status_label'] }}</td>
                                    <td class="px-3 py-3 text-gray-700">{{ $payment['paid_at_label'] }}</td>
                                    <td class="px-3 py-3 text-gray-500">{{ $payment['notes'] !== '' ? $payment['notes'] : '—' }}</td>
                                    <td class="px-3 py-3 text-right">
                                        @if ($payment['is_pending'])
                                            <button
                                                type="button"
                                                class="pcd-btn pcd-btn--primary pcd-btn--sm"
                                                wire:click="markAiAddonPaymentPaid({{ $payment['id'] }})"
                                                wire:loading.attr="disabled"
                                                wire:target="markAiAddonPaymentPaid"
                                            >
                                                Mark paid
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </article>
@endif
