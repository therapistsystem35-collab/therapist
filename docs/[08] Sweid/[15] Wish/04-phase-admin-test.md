# Phase 4 — Admin $1 test page

## Page

- Filament Admin → **Whish Pay** (`/admin-dashboard/whish-pay`)  
- Nav: Business (near Billing)  

## Features

1. **Pay $1 (test)** — creates `admin_test` intent, redirects to Whish  
2. **Event / error panel** — shows last (and recent) intents: status, externalId, last_error, event_log, provider snippets  
3. **Check status** — manual Get payment status for selected/latest intent (surfaces API errors on page)  
4. Config summary (enabled?, base URL, websiteUrl, public callback base) — **never** show secret  

## Why

Admin can verify prod Whish end-to-end with $1 and follow failures without digging in logs.  
