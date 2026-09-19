                <div class="is-card is-table-card">
                    <div class="is-table-header">
                        <div>
                            <h2 class="is-card-title">Transactions</h2>
                            <p class="sub mt-1">{{ $transactionsFilterRangeLabel }}</p>
                        </div>
                    </div>

                    <div class="tl-loading-table-anchor">
                        <x-loading.table-overlay
                            wire:target="nextPage, prevPage"
                        />

                    @if ($transactions->isEmpty())
                        <x-ui.empty-state
                            title="No transactions in this period."
                            description="Add a transaction from the Manage tab or change the period filter."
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
