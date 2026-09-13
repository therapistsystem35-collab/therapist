<article class="therapist-details__section-card therapist-details__section-card--subscription">
    <h2 class="therapist-details__section-title">Subscription</h2>

    <div class="therapist-details__sub-grid">
        <div class="therapist-details__kv">
            <p class="therapist-details__kv-label">Current plan</p>
            <p class="therapist-details__kv-value" x-text="subscriptionSummary.plan || '—'"></p>
        </div>

        <div class="therapist-details__kv">
            <p class="therapist-details__kv-label">Renewal date</p>
            <p class="therapist-details__kv-value" x-text="subscriptionSummary.renewalDate || '—'"></p>
        </div>

        <div class="therapist-details__kv">
            <p class="therapist-details__kv-label">Status</p>
            <p class="therapist-details__kv-value">
                <template x-if="subscriptionSummary.status !== ''">
                    <span
                        class="admin-dashboard__badge"
                        x-bind:class="`admin-dashboard__badge--${subscriptionStatusVariant()}`"
                        x-text="subscriptionSummary.status"
                    ></span>
                </template>
                <template x-if="subscriptionSummary.status === ''">
                    <span>—</span>
                </template>
            </p>
        </div>
    </div>

    <article
        class="therapist-details__sub-end therapist-details__sub-end--in-card"
        x-bind:class="`therapist-details__sub-end--${subscriptionSummary.endsState}`"
        aria-label="Subscription end date"
    >
        <span class="therapist-details__sub-end-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <rect x="3" y="4.5" width="18" height="16" rx="2.5"/>
                <path d="M3 9.5h18M8 2.5v4M16 2.5v4"/>
                <path d="M12 12.75v3.25M12 16h2.4"/>
            </svg>
        </span>
        <div class="therapist-details__sub-end-body">
            <p class="therapist-details__sub-end-label">Subscription ends</p>
            <template x-if="subscriptionSummary.endsState === 'none'">
                <div>
                    <p class="therapist-details__sub-end-value">No active subscription</p>
                    <p class="therapist-details__sub-end-sub">Assign a plan or add days to start the subscription window.</p>
                </div>
            </template>
            <template x-if="subscriptionSummary.endsState !== 'none'">
                <div>
                    <p class="therapist-details__sub-end-value" x-text="subscriptionSummary.endsAt"></p>
                    <p class="therapist-details__sub-end-sub" x-text="subscriptionEndsSubtext()"></p>
                </div>
            </template>
        </div>
        <span
            class="therapist-details__sub-end-badge"
            x-show="subscriptionSummary.endsState !== 'none'"
            x-cloak
            x-text="subscriptionEndsBadgeLabel()"
        ></span>
    </article>
</article>
