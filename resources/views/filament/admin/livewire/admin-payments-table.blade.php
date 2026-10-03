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

<div
    class="billing-page__table-block"
    x-data="{
        editAmountModalOpen: false,
        amountEditSubmitting: false,
        editingPaymentIdLocal: null,
        editAmountDraft: {
            id: '',
            amount: '',
            currency: 'USD',
            therapist_name: '',
            plan_name: '',
            invoice_number: '',
        },
        rowsById: {},
        syncRowsById() {
            var el = document.getElementById('admin-payment-rows-payload');
            if (!el || !el.textContent) {
                return;
            }
            try {
                this.rowsById = JSON.parse(el.textContent);
            } catch (error) {
                // keep existing map
            }
        },
        mapRowToEditDraft(row) {
            return {
                id: Number(row.id),
                amount: String(row.amount ?? ''),
                currency: String(row.currency || 'USD'),
                therapist_name: String(row.therapist_name ?? ''),
                plan_name: String(row.plan_name ?? ''),
                invoice_number: String(row.invoice_number ?? '—'),
            };
        },
        resetEditAmountDraft() {
            this.editingPaymentIdLocal = null;
            this.editAmountDraft = {
                id: '',
                amount: '',
                currency: 'USD',
                therapist_name: '',
                plan_name: '',
                invoice_number: '',
            };
        },
        openEditAmountById(id) {
            this.syncRowsById();
            var row = this.rowsById[String(id)] || this.rowsById[id];
            if (!row) {
                return;
            }
            this.editingPaymentIdLocal = Number(row.id);
            this.editAmountDraft = this.mapRowToEditDraft(row);
            this.editAmountModalOpen = true;
            this.$nextTick(() => {
                const input = document.getElementById('admin-payment-edit-amount');
                if (!input) {
                    return;
                }
                input.focus();
                input.select();
            });
        },
        closeEditAmountModal() {
            if (this.amountEditSubmitting) return;
            this.editAmountModalOpen = false;
            this.resetEditAmountDraft();
            $wire.resetEditForm();
        },
        closeEditAmountModalFromServer() {
            this.editAmountModalOpen = false;
            this.resetEditAmountDraft();
        },
        submitEditAmount(formEl) {
            if (this.amountEditSubmitting) return;
            if (!formEl || !formEl.reportValidity()) return;
            if (!this.editingPaymentIdLocal) return;
            this.amountEditSubmitting = true;
            $wire
                .submitEditAmountFromClient(Number(this.editingPaymentIdLocal), {
                    amount: this.editAmountDraft.amount,
                })
                .finally(() => { this.amountEditSubmitting = false; });
        },
        // Row action menus: one delegated scroll/resize listener, rAF-throttled, only while open.
        openActionsMenu: null,
        _actionsListening: false,
        _actionsRaf: null,
        _tableWrapEl: null,
        _onActionsTableScroll: null,
        _onActionsWinScrollOrResize: null,
        placeOpenActionsPanel() {
            const menu = this.openActionsMenu;
            if (! menu || ! menu.open) {
                return;
            }

            const panel = menu.querySelector('.billing-page__actions-panel');
            const trigger = menu.querySelector('summary');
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
        schedulePlaceOpenActionsPanel() {
            if (this._actionsRaf != null) {
                return;
            }

            this._actionsRaf = window.requestAnimationFrame(() => {
                this._actionsRaf = null;
                this.placeOpenActionsPanel();
            });
        },
        bindActionsReposition() {
            if (this._actionsListening) {
                return;
            }

            this._actionsListening = true;
            this._tableWrapEl = this.$el.querySelector('.billing-page__table-wrap');
            this._onActionsTableScroll = () => {
                if (this.openActionsMenu?.open) {
                    this.openActionsMenu.removeAttribute('open');
                }
                this.openActionsMenu = null;
                this.unbindActionsReposition();
            };
            this._onActionsWinScrollOrResize = () => this.schedulePlaceOpenActionsPanel();

            this._tableWrapEl?.addEventListener('scroll', this._onActionsTableScroll, { passive: true });
            window.addEventListener('scroll', this._onActionsWinScrollOrResize, { passive: true });
            window.addEventListener('resize', this._onActionsWinScrollOrResize, { passive: true });
        },
        unbindActionsReposition() {
            if (! this._actionsListening) {
                return;
            }

            this._actionsListening = false;
            this._tableWrapEl?.removeEventListener('scroll', this._onActionsTableScroll);
            window.removeEventListener('scroll', this._onActionsWinScrollOrResize);
            window.removeEventListener('resize', this._onActionsWinScrollOrResize);
            this._onActionsTableScroll = null;
            this._onActionsWinScrollOrResize = null;
            this._tableWrapEl = null;

            if (this._actionsRaf != null) {
                window.cancelAnimationFrame(this._actionsRaf);
                this._actionsRaf = null;
            }
        },
        onActionsMenuToggle(detailsEl) {
            if (detailsEl.open) {
                this.$el.querySelectorAll('details.billing-page__actions[open]').forEach((menu) => {
                    if (menu !== detailsEl) {
                        menu.removeAttribute('open');
                    }
                });
                this.openActionsMenu = detailsEl;
                this.$nextTick(() => this.placeOpenActionsPanel());
                this.bindActionsReposition();

                return;
            }

            if (this.openActionsMenu === detailsEl) {
                this.openActionsMenu = null;
                this.unbindActionsReposition();
            }
        },
    }"
    x-init="
        syncRowsById();
        const onPayloadUpdated = () => syncRowsById();
        document.addEventListener('livewire:morph.updated', onPayloadUpdated);
        document.addEventListener('livewire:navigated', onPayloadUpdated);
        document.addEventListener('livewire:navigating', () => unbindActionsReposition(), { once: true });
    "
    x-on:close-edit-payment-amount-modal.window="closeEditAmountModalFromServer()"
    x-on:billing-edit-amount="openEditAmountById($event.detail)"
    x-effect="document.body.style.overflow = editAmountModalOpen ? 'hidden' : ''"
>
    <script
        type="application/json"
        id="admin-payment-rows-payload"
        wire:key="admin-payment-rows-{{ collect($paginator->items())->pluck('id')->join('-') }}-{{ $paginator->count() }}"
    >@json($paymentRowsById)</script>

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
        <x-ui.empty-state
            :title="$paymentsUnfilteredCount === 0 ? 'No payments yet' : 'No payments match the selected filters'"
            :description="$paymentsUnfilteredCount === 0 ? 'Payments will appear here once therapists are billed.' : 'Try adjusting or clearing your filters.'"
            icon="banknotes"
        />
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
                            <td>
                                <button
                                    type="button"
                                    class="billing-page__amount-btn"
                                    x-on:click="openEditAmountById({{ (int) $row['id'] }})"
                                    aria-label="Edit amount for {{ $row['therapist_name_full'] ?? $row['therapist_name'] }}"
                                >
                                    <span class="billing-page__amount">{{ $row['amount'] }}</span>
                                    <x-heroicon-o-pencil class="billing-page__amount-edit-icon" aria-hidden="true" />
                                </button>
                            </td>
                            <td>
                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusToBadge($row['status_variant']) }}">
                                    {{ $row['status_label'] }}
                                </span>
                            </td>
                            <td>{{ $row['billing_date'] }}</td>
                            <td class="billing-page__actions-col">
                                <details
                                    class="billing-page__actions"
                                    x-on:toggle="onActionsMenuToggle($el)"
                                >
                                    <summary aria-label="Actions for {{ $row['therapist_name'] }}">
                                        <span class="billing-page__actions-trigger">
                                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                <circle cx="5" cy="12" r="1.75"/>
                                                <circle cx="12" cy="12" r="1.75"/>
                                                <circle cx="19" cy="12" r="1.75"/>
                                            </svg>
                                        </span>
                                    </summary>
                                    <div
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
                                        <button
                                            type="button"
                                            class="billing-page__action-item"
                                            role="menuitem"
                                            x-on:click.stop="
                                                $el.closest('details')?.removeAttribute('open');
                                                $dispatch('billing-edit-amount', {{ (int) $row['id'] }});
                                            "
                                        >
                                            Edit amount
                                        </button>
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

    <div wire:ignore>
        @include('filament.admin.livewire.partials.edit-payment-amount-modal')
    </div>
</div>
