@php
    use App\Filament\Admin\Pages\Therapist\TherapistDetails;

    $statusToBadge = static function (string $variant): string {
        return match ($variant) {
            'success' => 'success',
            'warning' => 'warning',
            'gray' => 'neutral',
            default => 'danger',
        };
    };
@endphp

<div class="billing-page__table-block">
    <div class="billing-page__filters" role="search">
        <div class="billing-page__filter billing-page__filter--search">
            <label class="billing-page__label" for="admin-billing-search">Search</label>
            <input
                id="admin-billing-search"
                type="search"
                class="billing-page__input"
                placeholder="Search therapist name or email..."
                wire:model.live.debounce.300ms="paymentSearch"
            />
        </div>

        <div class="billing-page__filter">
            <label class="billing-page__label" for="admin-billing-status">Payment status</label>
            <select id="admin-billing-status" class="billing-page__select" wire:model.live="paymentStatusFilter">
                <option value="all">All statuses</option>
                <option value="paid">Paid</option>
                <option value="pending">Pending</option>
                <option value="failed">Failed</option>
                <option value="overdue">Overdue</option>
                <option value="refunded">Refunded</option>
            </select>
        </div>

        <div class="billing-page__filter">
            <label class="billing-page__label" for="admin-billing-plan">Plan</label>
            <select id="admin-billing-plan" class="billing-page__select" wire:model.live="paymentPlanFilter">
                <option value="all">All plans</option>
                @foreach ($planOptions as $planId => $planName)
                    <option value="{{ $planId }}">{{ $planName }}</option>
                @endforeach
            </select>
        </div>

        <div class="billing-page__filter">
            <label class="billing-page__label" for="admin-billing-order">Order</label>
            <select id="admin-billing-order" class="billing-page__select" wire:model.live="paymentOrderFilter">
                <option value="newest">Newest first</option>
                <option value="oldest">Oldest first</option>
            </select>
        </div>

        <div class="billing-page__filter billing-page__filter--actions">
            <span class="billing-page__label billing-page__label--spacer" aria-hidden="true">&nbsp;</span>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                wire:click="clearFilters"
            >
                <span class="pcd-btn__label">Clear filters</span>
            </button>
        </div>
    </div>

    @if ($paymentsUnfilteredCount > 0)
        <p class="billing-page__result-summary" aria-live="polite">
            @if ($paymentsMatchingCount === $paymentsUnfilteredCount)
                {{ number_format($paymentsMatchingCount) }} payments
            @else
                {{ number_format($paymentsMatchingCount) }} matching
                <span class="billing-page__result-summary-muted">· {{ number_format($paymentsUnfilteredCount) }} total (unfiltered)</span>
            @endif
        </p>
    @endif

    @if ($paginator->total() === 0)
        <p class="billing-page__empty">
            @if ($paymentsUnfilteredCount === 0)
                No payments yet.
            @else
                No payments match the selected filters.
            @endif
        </p>
    @else
        <div class="billing-page__table-wrap">
            <table class="billing-page__table">
                <thead>
                    <tr>
                        <th>Therapist</th>
                        <th>Plan</th>
                        <th>Amount</th>
                        <th>Payment Status</th>
                        <th>Billing Date</th>
                        <th class="billing-page__actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($paginator as $row)
                        <tr wire:key="admin-payment-{{ $row['id'] }}">
                            <td>
                                <div class="billing-page__therapist">
                                    <span class="billing-page__avatar" aria-hidden="true">{{ $row['therapist_initials'] }}</span>
                                    <div class="billing-page__therapist-meta">
                                        <p
                                            class="billing-page__therapist-name"
                                            @if ($row['therapist_name_title'] !== '') title="{{ $row['therapist_name_title'] }}" @endif
                                        >
                                            {{ $row['therapist_name'] }}
                                        </p>
                                        <p
                                            class="billing-page__therapist-email"
                                            @if ($row['therapist_email_title'] !== '') title="{{ $row['therapist_email_title'] }}" @endif
                                        >
                                            {{ $row['therapist_email'] }}
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span
                                    class="billing-page__plan-chip"
                                    @if ($row['plan_name_title'] !== '') title="{{ $row['plan_name_title'] }}" @endif
                                >
                                    {{ $row['plan_name'] }}
                                </span>
                            </td>
                            <td><span class="billing-page__amount">{{ $row['amount'] }}</span></td>
                            <td>
                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusToBadge($row['status_variant']) }}">
                                    {{ $row['status_label'] }}
                                </span>
                            </td>
                            <td>{{ $row['billing_date'] }}</td>
                            <td class="billing-page__actions-col">
                                <details
                                    class="billing-page__actions"
                                    x-data="{
                                        placePanel() {
                                            const panel = this.$refs.panel;
                                            const trigger = this.$refs.trigger;
                                            if (! panel || ! trigger) {
                                                return;
                                            }

                                            const rect = trigger.getBoundingClientRect();
                                            const gap = 6;
                                            panel.style.position = 'fixed';
                                            panel.style.top = `${Math.round(rect.bottom + gap)}px`;
                                            panel.style.right = `${Math.round(window.innerWidth - rect.right)}px`;
                                            panel.style.left = 'auto';
                                            panel.style.zIndex = '80';
                                        },
                                        onTableScroll() {
                                            if (this.$root.open) {
                                                this.$root.removeAttribute('open');
                                            }
                                        },
                                    }"
                                    x-init="
                                        const wrap = $el.closest('.billing-page__table-wrap');
                                        if (wrap) {
                                            wrap.addEventListener('scroll', () => onTableScroll(), { passive: true });
                                        }
                                    "
                                    x-on:toggle="
                                        if ($el.open) {
                                            $el.closest('.billing-page')?.querySelectorAll('details.billing-page__actions[open]').forEach((menu) => {
                                                if (menu !== $el) {
                                                    menu.removeAttribute('open');
                                                }
                                            });
                                            $nextTick(() => placePanel());
                                        }
                                    "
                                    x-on:scroll.window="if ($el.open) { placePanel(); }"
                                    x-on:resize.window="if ($el.open) { placePanel(); }"
                                >
                                    <summary
                                        x-ref="trigger"
                                        aria-label="Actions for {{ $row['therapist_name'] }}"
                                    >
                                        <span class="billing-page__actions-trigger">
                                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                <circle cx="5" cy="12" r="1.75"/>
                                                <circle cx="12" cy="12" r="1.75"/>
                                                <circle cx="19" cy="12" r="1.75"/>
                                            </svg>
                                        </span>
                                    </summary>
                                    <div
                                        x-ref="panel"
                                        class="billing-page__actions-panel"
                                        role="menu"
                                        aria-label="Billing actions"
                                    >
                                        <span
                                            class="billing-page__action-item"
                                            @if ($row['invoice_number_title'] !== '') title="{{ $row['invoice_number_title'] }}" @endif
                                        >
                                            Invoice: {{ $row['invoice_number'] }}
                                        </span>
                                        @if ($row['therapist_profile_id'] !== null)
                                            <a
                                                class="billing-page__action-item"
                                                href="{{ TherapistDetails::getUrl(['therapist_id' => encrypt((int) $row['therapist_profile_id'])]) }}"
                                            >
                                                View therapist
                                            </a>
                                        @else
                                            <span class="billing-page__action-item billing-page__action-item--disabled">View therapist</span>
                                        @endif
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <x-ui.pagination-footer
            :total="$paginator->total()"
            :per-page="$paginator->perPage()"
            :current-page="$paginator->currentPage()"
            :has-more="$paginator->hasMorePages()"
            :has-prev="$paginator->currentPage() > 1"
            :next-cursor="(string) ($paginator->currentPage() + 1)"
            :prev-cursor="(string) ($paginator->currentPage() - 1)"
            on-next="gotoPage"
            on-prev="gotoPage"
            label="payments"
        />
    @endif
</div>
