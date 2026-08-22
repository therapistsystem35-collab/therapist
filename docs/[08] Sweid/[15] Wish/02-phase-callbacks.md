# Phase 2 — Callbacks & fulfillment

## Routes

| Method | Path | Role |
|--------|------|------|
| GET | `/whish/callback/success` | Whish server callback (CSRF exempt) |
| GET | `/whish/callback/failure` | Whish server callback (CSRF exempt) |
| GET | `/whish/redirect/success` | Browser after pay |
| GET | `/whish/redirect/failure` | Browser after failed attempt |

Query: `externalId` (and optional context) — Whish forwards our params unchanged.

## Fulfillment rules

1. Load intent by `externalId`  
2. Call Get payment status  
3. Only if `collectStatus === success` → fulfill once (idempotent)  
4. Failure callback → append event; leave intent payable/`pending`  
5. Subscription purpose → create Active subscription + Paid payment + update therapist quotas/ends_at  
6. Admin test purpose → mark success only (no subscription)  

## Security

- Do not trust callback alone  
- Idempotent: second success callback is a no-op after first fulfill  
