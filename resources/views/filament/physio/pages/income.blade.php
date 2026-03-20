<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/income.css') }}" rel="stylesheet">

    <div class="income-page">
        <div class="income-filters card-surface">
            <div class="income-filters-left">
                <span class="filters-label">Period</span>
                <div class="income-range-buttons">
                    <button type="button" class="filter active">Weekly</button>
                    <button type="button" class="filter">Monthly</button>
                    <button type="button" class="filter">Yearly</button>
                </div>
            </div>
            <div class="income-filters-right">
                <label class="filters-label" for="income-date-filter">Date</label>
                <input id="income-date-filter" type="date" class="date-filter">
            </div>
        </div>

        <div class="income-top">
            <div class="income-summary">
                <div class="summary-card revenue card-surface">
                    <p>Total Revenue</p>
                    <h2>$8,450</h2>
                    <span class="summary-meta positive">+12.4% vs last period</span>
                </div>
                <div class="summary-card expenses card-surface">
                    <p>Total Expenses</p>
                    <h2>$3,200</h2>
                    <span class="summary-meta negative">+4.1% operating costs</span>
                </div>
                <div class="summary-card profit card-surface">
                    <p>Net Profit</p>
                    <h2>$5,250</h2>
                    <span class="summary-meta neutral">62.1% margin</span>
                </div>
            </div>

            <div class="transaction-form card-surface">
                <div class="section-heading">
                    <span class="eyebrow">Quick entry</span>
                    <h2>Add Transaction</h2>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Type</label>
                        <select>
                            <option>Income</option>
                            <option>Expense</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Description</label>
                        <input type="text" placeholder="Session payment / Rent / Electricity">
                    </div>
                    <div class="form-group">
                        <label>Amount</label>
                        <input type="number" placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label>Date</label>
                        <input type="date">
                    </div>
                </div>
                <button type="button" class="add-transaction">Add Transaction</button>
            </div>
        </div>

        <div class="income-charts">
            <div class="income-chart card card-surface">
                <div class="section-heading">
                    <span class="eyebrow">Overview</span>
                    <h2>Revenue vs Expenses</h2>
                </div>
                <div class="chart-wrap">
                    <canvas id="incomeChart"></canvas>
                </div>
            </div>
            <div class="expense-chart card card-surface">
                <div class="section-heading">
                    <span class="eyebrow">Allocation</span>
                    <h2>Expense Breakdown</h2>
                </div>
                <div class="chart-wrap doughnut-wrap">
                    <canvas id="expenseChart"></canvas>
                </div>
            </div>
        </div>

        <div class="transaction-card card-surface">
            <div class="section-heading">
                <span class="eyebrow">Recent activity</span>
                <h2>Transactions</h2>
            </div>
            <div class="table-wrap">
                <table class="transaction-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Debit (Expense)</th>
                            <th>Credit (Income)</th>
                            <th class="actions-column">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Mar 3</td>
                            <td>
                                <div class="transaction-details">
                                    <span class="transaction-title">Patient Session</span>
                                    <span class="transaction-subtitle">Consultation income</span>
                                </div>
                            </td>
                            <td><span class="amount amount-empty">-</span></td>
                            <td><span class="amount amount-income">+$80</span></td>
                            <td class="actions-cell">
                                <button type="button" class="table-action">Edit</button>
                                <button type="button" class="table-action danger">Delete</button>
                            </td>
                        </tr>
                        <tr>
                            <td>Mar 5</td>
                            <td>
                                <div class="transaction-details">
                                    <span class="transaction-title">Clinic Rent</span>
                                    <span class="transaction-subtitle">Facility overhead</span>
                                </div>
                            </td>
                            <td><span class="amount amount-expense">-$1,200</span></td>
                            <td><span class="amount amount-empty">-</span></td>
                            <td class="actions-cell">
                                <button type="button" class="table-action">Edit</button>
                                <button type="button" class="table-action danger">Delete</button>
                            </td>
                        </tr>
                        <tr>
                            <td>Mar 7</td>
                            <td>
                                <div class="transaction-details">
                                    <span class="transaction-title">Electricity Bill</span>
                                    <span class="transaction-subtitle">Utilities expense</span>
                                </div>
                            </td>
                            <td><span class="amount amount-expense">-$320</span></td>
                            <td><span class="amount amount-empty">-</span></td>
                            <td class="actions-cell">
                                <button type="button" class="table-action">Edit</button>
                                <button type="button" class="table-action danger">Delete</button>
                            </td>
                        </tr>
                        <tr>
                            <td>Mar 9</td>
                            <td>
                                <div class="transaction-details">
                                    <span class="transaction-title">Patient Session</span>
                                    <span class="transaction-subtitle">Follow-up payment</span>
                                </div>
                            </td>
                            <td><span class="amount amount-empty">-</span></td>
                            <td><span class="amount amount-income">+$120</span></td>
                            <td class="actions-cell">
                                <button type="button" class="table-action">Edit</button>
                                <button type="button" class="table-action danger">Delete</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('js/filament/filament/income.js') }}"></script>
</x-filament::page>

