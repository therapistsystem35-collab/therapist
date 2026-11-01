# F15 — Income statement

Live Filament page stays `income-statement`. React preview: `/next/physio-dashboard/income-statement`.

`GET /api/physio/income-statement` loads `IncomeStatementReportService` for the same period window as the Filament page. Query fields are `period` (`weekly`, `monthly`, `yearly`), `dateFrom`, and `dateTo`. An incomplete or inverted pair returns 422 on `dateFrom`, matching the Livewire apply rule. Totals, the trend series, and the expense breakdown are in `statement`. Amount strings are formatted with the therapist's display currency.

`transactions` is the same cursor page the Livewire table loads (`TransactionService::listTransactions`, 20 per page). Row ids are EncryptedIds. `cursor` pages forward and back.

`PUT /api/physio/income-statement/currency` persists `USD` or `LBP` through `UpdateTherapistCurrencyAction` and keeps the profile's existing LBP rate. `POST /api/physio/ui-prefs/period` stores the shared period cookie.

Export PDF posts to the existing `/physio-dashboard/exports/income-statement` route.

CSS: `income-statement.css` plus the IncomeStatement registry bundle.

Known gaps: quick entry, and the create, edit, and delete transaction modals stay on the Filament page.
