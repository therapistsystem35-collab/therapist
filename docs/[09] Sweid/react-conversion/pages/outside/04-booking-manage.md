# X3 — Booking manage

The patient's private link. React host: `GET /next/booking/{token}/{path?}`. It uses the same `spa-booking` document and `booking-public.css` as the public flow.

Step data stays on `/booking/{token}`. A browser still gets the Blade page or a redirect. `Accept: application/json` gets the same envelope as the public flow (`screen`, `locale`, `dir`, `copy`, `props`) from `BookingPageResponse`. Redirects become `{redirect: path}`. A redirect to another site (Add to Google Calendar) stays an absolute URL with `external: true`.

| Screen | URL | JSON `screen` |
|---|---|---|
| Show | `GET /booking/{token}` | `manage` |
| Cancel confirm | `GET /booking/{token}/cancel/{request\|appointment}` | `manage-confirm` |
| After cancel | `POST` the confirm URL | `{redirect}` back to the show path, flash `manage_notice` on the next GET |
| Unknown token | any manage URL | `manage-gone` (404) |
| Too many lookups | any manage URL | `manage-limited` (429) |

`props.screen` is what the page may offer (details, keep the link, cancel, book again, calendar). `props.summary` is the day, time, length and place. The copy field shows `props.manageUrl`, the live `/booking/{token}` address.

Known gap: the header card (photo, location line) from `booking.layout` is not drawn on this screen. The summary card carries the place.
