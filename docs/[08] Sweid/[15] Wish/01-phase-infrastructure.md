# Phase 1 — Whish client & intents

## Files (target)

| Layer | Path |
|-------|------|
| Config | `config/services.php` (`whish`) |
| Client | `app/Domains/Subscriptions/Whish/WhishPayClient.php` |
| Model | `app/Domains/Subscriptions/Whish/Models/WhishPaymentIntent.php` |
| Migration | `database/migrations/*_create_whish_payment_intents_table.php` |
| Enums | `WhishPaymentPurpose`, `WhishPaymentIntentStatus` |

## Intent fields

- `external_id` (unique string)  
- `purpose` (`admin_test` \| `subscription`)  
- `amount`, `currency`  
- `status`  
- `collect_url`  
- `subscription_id`, `payment_id` (nullable)  
- `initiated_by_user_id`  
- `context` JSON (plan_id, duration_months, therapist ids)  
- `event_log` JSON (append-only debug trail for Admin page)  
- `last_error`  
- `provider_response`  
- `payer_phone`  

## Client rules

- Headers: `channel`, `secret`, `websiteUrl`, `User-Agent`, `Content-Type: application/json`  
- Success = body `status === true` and `code === null`  
- Body `status === false` + `code === "500"` → pending/unknown (do not mark failed)  
- Never log `secret`  
