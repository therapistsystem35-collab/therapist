# X4 Appointment links

Live URLs `/map/{code}` and `/contact/{code}` stay Blade, including the redirect to a map or WhatsApp link. `Accept: application/json` returns the same target: `{redirect}` when the button leaves the site, or the bilingual page (`found`, location, address, the phone the page already shows, and the en/ar copy). Unknown and expired codes stay a 404 with the same gone copy. The JSON does not add the appointment id.

React host: `GET /next/map/{code}` and `GET /next/contact/{code}` (`spa-public.blade.php`, `booking-public.css`). A redirect is `location.replace` to the same URL the Blade response uses.
