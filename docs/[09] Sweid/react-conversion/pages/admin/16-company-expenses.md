# A16 Company expenses

URL `/admin-dashboard/company-expenses`. Filament `CompanyExpenses` redirects to `/next` when the preview is on.

API `AdminCompanyExpenseController`: list (10 per page, category + paid-date presets, custom range requires both dates), create, update, delete, category create / update / deactivate. Amounts are stored by `CreateCompanyExpenseAction` / `UpdateCompanyExpenseAction` in USD and labeled with `CurrencyFormatter`. Ids are `EncryptedId`.

React `CompanyExpenses.tsx`. Header `Company Expenses - react`. Page CSS `company-expenses.css`. Bundles `adminBundleStyles('CompanyExpenses')`.
