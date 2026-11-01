# A13 — Plan details

Page at `/admin-dashboard/plan-details?plan_id=`. While `REACT_PREVIEW` is on, that URL redirects to `/next` and the id is an `EncryptedId`.

- `GET /api/admin/subscription-plans/{plan}/details` — limits, subscriptions, and discounts. Numeric ids stay off the payload.
- `PUT /api/admin/subscription-plans/{plan}` — the existing plan update.
- `DELETE /api/admin/subscription-plans/{plan}` — refused while subscriptions still use the plan.
- `POST /api/admin/subscription-plans/{plan}/discounts` and `PATCH .../discounts/{discount}` — create a discount, or turn one on or off. One active discount at a time.
