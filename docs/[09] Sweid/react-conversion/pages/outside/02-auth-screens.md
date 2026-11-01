# X1 — Auth screens after login

Login itself is `01-login.md`. These screens use the same host (`spa-auth.blade.php`), `login.css`, and the existing POST routes. A browser still gets a redirect. `Accept: application/json` gets `{redirect, status, error, errors}` from `AuthSpaResponse`, with the target under `/next`.

| Screen | Host | POST |
|---|---|---|
| Forgot password | `/next/forgot-password` | `/forgot-password` (`input`, Turnstile) |
| Reset code | `/next/verify-reset-otp` | `/verify-reset-otp`, resend `/verify-reset-otp/resend` |
| New password | `/next/reset-password/{token}` | `/reset-password` |
| Two-factor challenge | `/next/two-factor-challenge` | `/two-factor-challenge` |
| Confirm password | `/next/user/confirm-password` | `/user/confirm-password` |
| Verify email | `/next/email/verify` | `/email/verification-notification`, `/logout` |
| Activate | `/next/activate/{token}` | `/activate/{token}` (Turnstile). Expired and consumed are separate states. Invalid is 404. |

The live Blade URLs are unchanged. They switch together only after every auth screen is cut over.

Known gaps: the verify-email resend still follows Fortify's redirect (the client treats a non-JSON 200 as sent). Password show/hide on reset matches the login control only as a plain password field.
