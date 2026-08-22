# Whish Pay — Phase plan (TheraLink)

> **Status:** Implemented (v1 code landed)  
> **Scope:** Physio self-subscribe via Whish + Admin $1 live test page  
> **Currency:** USD only  
> **Refunds:** Out of scope (v1)  
> **Admin assign plan:** Stays direct (demo/manual gateway) — no Whish  
> **Free trial:** Admin-assign only  

Docs: [Whish Pay partner guide](https://whish-partners.pages.dev/whish-pay-9z366gc6922w/)

---

## Decisions locked

| # | Decision |
|---|----------|
| 1 | Physio pays via Whish; admin assigns plans without Whish |
| 2 | USD only |
| 3 | Production Whish API + prod keys (env only — never commit) |
| 4 | `websiteUrl` header = value Whish issued (config) |
| 5 | Activate subscription **only after** `collectStatus === success` |
| 6 | Duration reset from now (same as today) after success |
| 7 | Unique `externalId` per attempt |
| 8 | No refunds in v1 |
| 9 | Free trial not in self-checkout |
| 10 | Callbacks: GET + verify via Get payment status + idempotent fulfill |

---

## Phase 0 — Docs & config contract

**Goal:** Shared vocabulary and env shape before code.

**Deliverables:**
- This folder (`docs/[08] Sweid/[15] Wish/`)
- Env keys documented (no secrets in git)

**Env (examples only):**
```
WHISH_ENABLED=false
WHISH_BASE_URL=https://api.whish.money/itel-service/api
WHISH_CHANNEL=
WHISH_SECRET=
WHISH_WEBSITE_URL=https://theralink.cloud/home
WHISH_CURRENCY=USD
WHISH_PUBLIC_BASE_URL=   # tunnel/staging when APP_URL is localhost
WHISH_USER_AGENT=TheraLink/1.0 (https://theralink.cloud; info@theralink.cloud)
```

**Local testing note:** Whish rejects localhost callback URLs. Use `WHISH_PUBLIC_BASE_URL` with a public tunnel, or deploy to a public host.

---

## Phase 1 — Infrastructure (HTTP client + intents)

**Goal:** Talk to Whish safely; store every attempt for debugging.

**Deliverables:**
- `config/services.php` → `whish`
- `WhishPayClient` — create payment, get status (branch on body `status`/`code`, not HTTP alone)
- Table `whish_payment_intents` with `event_log` + `last_error` for Admin follow-up
- Domain enums: purpose (`admin_test` | `subscription`), intent status

**Done when:** Client unit-tested with `Http::fake`; intents persist events.

---

## Phase 2 — Callbacks & fulfillment

**Goal:** Trust Whish only after status confirm; never double-activate.

**Deliverables:**
- Public GET routes (CSRF exempt): success/failure callbacks
- Redirect routes for browser thank-you / failure pages
- `FulfillWhishPaymentAction` — verify status → mark intent → (subscription path) create paid payment + activate plan
- Failure callback only logs; does **not** cancel (link may still be payable)

**Done when:** Feature tests cover success, failure-attempt, duplicate callback idempotency.

---

## Phase 3 — Physio subscribe wiring

**Goal:** Confirm plan → redirect to Whish `collectUrl` → activate after paid.

**Deliverables:**
- Split self-subscribe: start checkout (pending intent) vs fulfill (after success)
- Keep `DemoSubscriptionPaymentGateway` when `WHISH_ENABLED=false`
- Physio UI redirects instead of instant thank-you when Whish on
- Success redirect returns to subscription page with flash

**Done when:** Feature test with faked Whish create + callback fulfill.

---

## Phase 4 — Admin Whish test page ($1)

**Goal:** Admin can pay $1 and see every error / status on one page.

**Deliverables:**
- Filament Admin page **Whish Pay** (System/Business)
- Button: **Pay $1 (test)**
- Panel: last intent status, collect URL, event log, last error, status-check button
- Same callback/fulfill path as physio (`purpose=admin_test` → no subscription)

**Done when:** Admin Livewire test + client error surfaces on page.

---

## Phase 5 — Hardening

**Goal:** Safe ops.

**Deliverables:**
- Secrets only in env; rotate if leaked in chat
- Optional poll job later if callbacks missed (not required for v1)
- IP allowlist note for callbacks (ops)

---

## Flow (happy path)

```
Physio/Admin clicks pay
  → Create intent + POST /payment/whish
  → Redirect to collectUrl
  → Whish GET successCallback?externalId=…
  → POST /payment/collect/status → success
  → Fulfill (admin_test: log only | subscription: activate plan)
  → Browser lands on successRedirect
```

---

## Out of scope (v1)

- Refunds  
- LBP  
- Add-on Whish checkout  
- Admin assign via Whish  
