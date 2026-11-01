# F2 Subscription

URL `/physio-dashboard/subscription`. The Filament page redirects to `/next` when the preview is on. A locked therapist can still open this page.

`GET /api/physio/subscription` returns the current plan, usage, the 30-day trend, and the paid plans. Plan ids are encrypted. The amount is fixed by the server when `POST /api/physio/subscription` runs. A Whish checkout returns `{redirect}` and the browser follows it. Demo checkout returns the thank-you summary. `POST /api/physio/subscription/cancel` uses the existing cancellation service. History is `GET /api/physio/subscription/history`.

CSS: `subscription.css` plus the Subscription registry bundle.
