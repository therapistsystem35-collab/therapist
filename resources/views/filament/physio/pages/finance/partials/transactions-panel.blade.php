                @php
                    $txHasCustomRange = $transactionsFilter === 'custom'
                        && ! blank($transactionsFilterFrom)
                        && ! blank($transactionsFilterTo);
                    $txFilterSummary = match ($transactionsFilter) {
                        'daily' => 'Daily',
                        'weekly' => 'Weekly',
                        'monthly' => 'Monthly',
                        'custom' => 'Custom range',
                        default => 'All',
                    };
                @endphp
                <div class="is-card is-table-card">
                    <div class="is-table-header">
                        <div>
                            <h2 class="is-card-title">Transactions</h2>
                            <p class="sub mt-1">{{ $transactionsFilterRangeLabel }}</p>
                        </div>

                        <div class="is-table-header__filters">
                            <div class="is-filter-dropdown">
                            <x-laralcn.dropdown-menu align="end" class="is-filter-menu">
                                <x-slot:trigger>
                                    <button
                                        type="button"
                                        @class(['is-filter-btn', 'is-filter-btn--active' => $txHasCustomRange])
                                        title="Table period and date range"
                                        aria-label="Table period and date range"
                                    >
                                        <x-heroicon-o-funnel class="is-filter-btn__icon" aria-hidden="true" />
                                        <span class="is-filter-btn__label">{{ $txFilterSummary }}</span>
                                    </button>
                                </x-slot:trigger>

                                <div class="is-filters-popover">
                                    <label class="is-filters-popover__label" for="is-tx-period-filter">Table period</label>
                                    <select
                                        id="is-tx-period-filter"
                                        class="is-filters-popover__select"
                                        wire:change="setTransactionsFilter($event.target.value)"
                                        aria-label="Filter table by period"
                                    >
                                        <option value="daily" @selected($transactionsFilter === 'daily')>Daily</option>
                                        <option value="weekly" @selected($transactionsFilter === 'weekly')>Weekly</option>
                                        <option value="monthly" @selected($transactionsFilter === 'monthly')>Monthly</option>
                                        <option value="all" @selected($transactionsFilter === 'all')>All</option>
                                    </select>

                                    <label class="is-filters-popover__label" for="is-tx-date-from">Date range</label>
                                    <div class="is-filters-popover__dates">
                                        <input
                                            type="date"
                                            id="is-tx-date-from"
                                            wire:model.live="transactionsFilterFrom"
                                            aria-label="Transactions from date"
                                        >
                                        <span class="is-filters-popover__sep">to</span>
                                        <input
                                            type="date"
                                            id="is-tx-date-to"
                                            wire:model.live="transactionsFilterTo"
                                            aria-label="Transactions to date"
                                        >
                                    </div>

                                    <div class="is-filters-popover__actions">
                                        <button
                                            type="button"
                                            class="pcd-btn pcd-btn--primary pcd-btn--section-edit pcd-btn--compact"
                                            wire:click="applyTransactionsCustomRange"
                                            x-on:click="open = false"
                                            @disabled(! $this->canApplyTransactionsCustomRange())
                                            wire:loading.attr="disabled"
                                            wire:target="applyTransactionsCustomRange"
                                        >
                                            <x-loading.busy-button wire-target="applyTransactionsCustomRange" idle-label="Apply" busy-label="Applying…" />
                                        </button>
                                        @if ($txHasCustomRange)
                                            <button
                                                type="button"
                                                class="pcd-btn pcd-btn--ghost pcd-btn--section-edit pcd-btn--compact"
                                                wire:click="clearTransactionsCustomRange"
                                                x-on:click="open = false"
                                                aria-label="Clear transactions date range"
                                            >
                                                <span class="pcd-btn__label">Clear</span>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </x-laralcn.dropdown-menu>
                            </div>
                        </div>
                    </div>

                    <div class="tl-loading-table-anchor">
                        <x-loading.table-overlay
                            wire:target="nextPage, prevPage, setTransactionsFilter, applyTransactionsCustomRange, clearTransactionsCustomRange"
                        />

                    @if ($transactions->isEmpty())
                        <x-ui.empty-state
                            title="No transactions in this period."
                            description="Add a transaction from the Manage tab or change the table filter."
                        >
                            <x-slot:icon>
                                <x-ui.icon name="receipt-off" class="tl-empty-state__icon" />
                            </x-slot:icon>
                        </x-ui.empty-state>
                    @else
                        <p class="is-table-scroll-hint">Swipe horizontally to see all columns</p>
                        <div class="is-table-scroll">
                        <table class="is-table" aria-label="Transactions">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Description</th>
                                    <th>Credit (Income)</th>
                                    <th>Debit (Expense)</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($transactions as $tx)
                                    @php
                                        $txType = $tx->type instanceof \App\Domains\Finance\Enums\TransactionType
                                            ? $tx->type->value
                                            : (string) $tx->type;
                                        $txDesc = $tx->description ?? $tx->category?->name ?? '—';
                                        $txDate = $tx->transaction_date instanceof \Carbon\Carbon
                                            ? $tx->transaction_date->format('M d, Y')
                                            : \Carbon\Carbon::parse($tx->transaction_date)->format('M d, Y');
                                        $txAmount = (float) $tx->amount;
                                    @endphp
                                    <tr>
                                        <td data-label="Date">{{ $txDate }}</td>
                                        <td data-label="Description">
                                            <span>{{ $txDesc }}</span>
                                            @if ($tx->description && $tx->category)
                                                <br><span class="is-table-category-sub">{{ $tx->category->name }}</span>
                                            @endif
                                        </td>
                                        <td data-label="Credit">
                                            @if ($txType === 'income')
                                                <span class="is-amount-credit">+{{ $formatter::format($txAmount, $displayCurrency, $lbpRate) }}</span>
                                            @else
                                                <span class="is-amount-null">—</span>
                                            @endif
                                        </td>
                                        <td data-label="Debit">
                                            @if ($txType === 'expense')
                                                <span class="is-amount-debit">-{{ $formatter::format($txAmount, $displayCurrency, $lbpRate) }}</span>
                                            @else
                                                <span class="is-amount-null">—</span>
                                            @endif
                                        </td>
                                        <td data-label="Actions">
                                            <div class="is-table-actions">
                                                <button
                                                    type="button"
                                                    class="pcd-icon-btn pcd-icon-btn--edit"
                                                    title="Edit"
                                                    x-on:click.stop="openEditById({{ (int) $tx->id }})"
                                                    aria-label="Edit transaction"
                                                >
                                                    <x-ui.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                                                </button>
                                                <button
                                                    type="button"
                                                    class="pcd-icon-btn pcd-icon-btn--danger"
                                                    title="Delete"
                                                    x-on:click.stop="openDeleteModal({{ (int) $tx->id }}, @js($txDesc))"
                                                    aria-label="Delete transaction"
                                                >
                                                    <x-ui.icon name="trash" class="pcd-icon" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        </div>

                        <div class="is-pagination-wrap">
                        <x-ui.pagination-footer
                            :total="$this->transactionCount"
                            :per-page="20"
                            :current-page="$this->currentPage"
                            :has-more="$transactions->hasMorePages()"
                            :has-prev="$transactions->previousCursor() !== null"
                            :next-cursor="$transactions->nextCursor()?->encode() ?? ''"
                            :prev-cursor="$transactions->previousCursor()?->encode() ?? ''"
                            on-next="nextPage"
                            on-prev="prevPage"
                            label="transactions"
                        />
                        </div>
                    @endif
                    </div>{{-- /tl-loading-table-anchor --}}
                </div>
