# Phase 3 — Physio subscribe

## Behavior

| `WHISH_ENABLED` | Confirm subscribe |
|-----------------|-------------------|
| `false` | Existing demo: instant activate + thank-you modal |
| `true` | Create intent → redirect to Whish `collectUrl` |

## After Whish success

Same business rules as demo activate:

- Cancel other active subscriptions  
- Create Active subscription + Paid payment (`payment_provider=whish`)  
- Set `subscription_ends_at` from now + duration  
- Apply plan quotas  
- Audit log  

## UI

- Redirect away on confirm when Whish on  
- Landing: subscription page with success/failure flash from redirect routes  
