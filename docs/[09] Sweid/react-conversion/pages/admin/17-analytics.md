# A17 Analytics

URL `/admin-dashboard/analytics`. Filament `Analytics` redirects to `/next` when the preview is on, before the deferred section load.

API `AdminAnalyticsController` calls `AdminAnalyticsService` for the filter, cache label, and each section view. Plan and therapist filters are `EncryptedId`. Therapist links use the profile id re-encoded as `therapist_id`. `profile_id` is not returned. CSV export stays `POST /admin-dashboard/exports/analytics`; encrypted plan and therapist ids are decrypted before the existing integer rules.

React `Analytics.tsx`. Header `Analytics - react`. Chart drawing is the existing page script (`adminAnalyticsRuntime.js`) against the same section JSON. Styles are the page's `<style>` block, copied to `public/css/filament/Admin/Pages/admin-analytics.css` so the SPA can load them. Bundles `adminBundleStyles('Analytics')`.
