# A19 AI brief limits

URL `/admin-dashboard/ai-brief-limits`. Filament `CaseBriefLimits` redirects to `/next` when the preview is on.

API `AdminCaseBriefLimitController` uses the existing create, update, and toggle actions. The request limit is the integer the admin submits (1–500). An update below requests already used is rejected with the same message as the Filament page, and the stored limit is left unchanged. Therapist and limit ids are `EncryptedId`.

React `CaseBriefLimits.tsx`. Header `AI Brief Limits - react`. Page CSS `ai-brief-limits.css`.
