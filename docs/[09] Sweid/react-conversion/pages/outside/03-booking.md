# X2 — Public booking

React host: `GET /next/book/{slug}/{path?}` (`spa-booking.blade.php`). It loads `resources/css/booking-public.css` through Vite, the same entry the Blade flow uses. `booking-public.js` is not loaded.

Step data is the existing `/book/{slug}/…` routes. A browser still gets the Blade page or a redirect. `Accept: application/json` gets `{screen, locale, dir, copy, nav, props}` from `BookingPublicController::page()` (the Blade view is rendered so the header composers still run, then discarded). Redirects become `{redirect: path}` via `BookingJsonRedirect` (301 stays 301).

Screens: landing, location, time, times, details, code, review, done, notice, taken, closed, inactive.

`copy` is `trans('booking')` for the current locale. `?lang=en|ar` is a full reload so `BookingPublicPage` sets the `tl_locale` cookie.

Known gaps: the calendar is a row of day links, not the `booking-public.js` keyboard calendar. The code step is the single field. Phone buttons and the directions line in the header are not drawn yet. Turnstile renders on details and review; the honeypot field is `website`.
