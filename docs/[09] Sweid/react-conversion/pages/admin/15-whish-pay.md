# A15 — Whish Pay

Page at `/admin-dashboard/whish-pay`. While `REACT_PREVIEW` is on, that URL redirects to `/next/admin-dashboard/whish-pay`. A Whish browser return still comes back through `/whish/redirect/success` and `/whish/redirect/failure`, then this page shows the same flash.

- `GET /api/admin/whish-pay` — configuration and the latest 15 intents. The channel and secret are not in the response. Amounts stay two decimals.
- `POST /api/admin/whish-pay/test-checkout` — the existing $1 admin test. The amount is fixed on the server. A collect URL is opened as returned by Whish.
- `POST /api/admin/whish-pay/intents/{externalId}/refresh` — the existing status check for that Whish reference.
