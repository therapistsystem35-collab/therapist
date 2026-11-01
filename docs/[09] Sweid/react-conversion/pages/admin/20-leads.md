# A20 Leads

URL `/admin-dashboard/leads`. Filament `Leads` redirects to `/next` when the preview is on.

API `AdminLeadController` uses the existing create and update actions, and the repository delete the Filament page already uses. The stored phone is the number the action normalizes from the submitted E.164 value. A duplicate number is rejected with “This number is already a lead.” and the existing row is left unchanged. Lead ids are `EncryptedId`.

React `Leads.tsx`. Header `Leads - react`. Page CSS `leads.css`.
