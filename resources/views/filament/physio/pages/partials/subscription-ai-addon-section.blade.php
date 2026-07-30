@if ($this->aiAssistantAddon['enabled'])
    @php
        $aiAddon = $this->aiAssistantAddon;
        $isActive = (bool) ($aiAddon['is_active'] ?? false);
        $canCancel = (bool) ($aiAddon['can_cancel'] ?? false);
        $badgeVariant = $isActive ? 'active' : 'inactive';
    @endphp

    <section
        class="physio-subscription-addons"
        aria-labelledby="physio-subscription-addons-heading"
    >
        <div class="physio-subscription-addons__head">
            <div>
                <h2 id="physio-subscription-addons-heading" class="physio-subscription-addons__title">
                    Add-ons
                </h2>
                <p class="physio-subscription-addons__subtitle">
                    Optional products you can add alongside your plan.
                </p>
            </div>
        </div>

        <article
            class="physio-subscription-addons__card {{ $isActive ? 'physio-subscription-addons__card--active' : '' }}"
            aria-label="AI Assistant add-on"
        >
            <div class="physio-subscription-addons__card-head">
                <div class="physio-subscription-addons__card-identity">
                    <span class="physio-subscription-addons__icon" aria-hidden="true">
                        <x-heroicon-o-sparkles class="size-4" />
                    </span>
                    <div>
                        <p class="physio-subscription-addons__label">AI Assistant</p>
                        <p class="physio-subscription-addons__value">
                            @if ($isActive)
                                Active add-on
                            @else
                                Smart chat for your practice
                            @endif
                        </p>
                    </div>
                </div>
                <span class="physio-subscription-addons__badge physio-subscription-addons__badge--{{ $badgeVariant }}">
                    {{ $isActive ? 'Active' : 'Inactive' }}
                </span>
            </div>

            @if ($isActive)
                <div class="physio-subscription-addons__stats">
                    @if ($aiAddon['started_at'] ?? null)
                        <div class="physio-subscription-addons__stat">
                            <span class="physio-subscription-addons__stat-label">Started</span>
                            <span class="physio-subscription-addons__stat-value">{{ $aiAddon['started_at'] }}</span>
                        </div>
                    @endif
                    @if ($aiAddon['period_ends_at'] ?? null)
                        <div class="physio-subscription-addons__stat">
                            <span class="physio-subscription-addons__stat-label">Period ends</span>
                            <span class="physio-subscription-addons__stat-value">{{ $aiAddon['period_ends_at'] }}</span>
                        </div>
                    @endif
                    <div class="physio-subscription-addons__stat">
                        <span class="physio-subscription-addons__stat-label">Auto-renew</span>
                        <span class="physio-subscription-addons__stat-value">
                            {{ ($aiAddon['auto_renew'] ?? false) ? 'On' : 'Off' }}
                        </span>
                    </div>
                    <div class="physio-subscription-addons__stat">
                        <span class="physio-subscription-addons__stat-label">Monthly</span>
                        <span class="physio-subscription-addons__stat-value">{{ $aiAddon['price_formatted'] }}</span>
                    </div>
                </div>

                @if (! ($aiAddon['auto_renew'] ?? true) && ($aiAddon['period_ends_at'] ?? null))
                    <p class="physio-subscription-addons__note">
                        Auto-renew is off. Access continues until {{ $aiAddon['period_ends_at'] }}.
                    </p>
                @endif

                @if ($canCancel)
                    <div class="physio-subscription-addons__footer">
                        <button
                            type="button"
                            class="physio-subscription-addons__cancel-btn"
                            wire:click="cancelAiAssistantAddon"
                            wire:loading.attr="disabled"
                            wire:target="cancelAiAssistantAddon"
                        >
                            Cancel AI Assistant
                        </button>
                    </div>
                @endif
            @else
                <div class="physio-subscription-addons__offer">
                    <div class="physio-subscription-addons__price-block">
                        <span class="physio-subscription-addons__price">{{ $aiAddon['price_formatted'] }}</span>
                        <span class="physio-subscription-addons__price-period">/ month</span>
                    </div>
                    <p class="physio-subscription-addons__caption">
                        Activate instantly — no payment confirmation step required.
                    </p>
                </div>

                <div class="physio-subscription-addons__footer">
                    <button
                        type="button"
                        class="physio-subscription-addons__subscribe-btn"
                        wire:click="purchaseAiAssistantAddon"
                        wire:loading.attr="disabled"
                        wire:target="purchaseAiAssistantAddon"
                    >
                        <span wire:loading.remove wire:target="purchaseAiAssistantAddon">Subscribe</span>
                        <span wire:loading wire:target="purchaseAiAssistantAddon">Subscribing…</span>
                    </button>
                </div>
            @endif
        </article>
    </section>
@endif
