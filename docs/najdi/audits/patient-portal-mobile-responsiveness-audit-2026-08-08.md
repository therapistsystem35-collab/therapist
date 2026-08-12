# Patient Portal Mobile Responsiveness Audit — 2026-08-08

Phase 1 only. No application code was changed.

## Method

- Browser: local Chromium from `mcr.microsoft.com/playwright:v1.62.0-noble`, driven over CDP.
- App: `http://127.0.0.1:8080`, existing Docker stack.
- Authenticated user: existing demo patient `patient1@example.com`, via an ephemeral cache-backed Laravel session cookie.
- Viewports: 360, 375, 414, 768, 1024.
- Screenshot output: `/tmp/patient-mobile-audit/*.png`.
- Metrics output: `/tmp/patient-mobile-audit/results.json`.

Activation token note: existing `account_activation_tokens` rows store only hashes, so no plaintext `/activate/{token}` URL was available without creating new activation data. The activation page was audited from source and shared auth CSS; login was captured visually.

## Global Findings

- Patient panel viewport meta exists through Filament base layout as `width=device-width, initial-scale=1`, but it does not include `viewport-fit=cover` (`resources/views/vendor/filament-panels/components/layout/base.blade.php:23`).
- Login and activation public views include `width=device-width, initial-scale=1.0`, but also do not include `viewport-fit=cover` (`resources/views/auth/login.blade.php:5`, `resources/views/auth/activate.blade.php:5`).
- Safe-area CSS exists for the patient mobile sidebar panel (`public/css/filament/Patient/laralcn-sidebar.css:223`), but the global meta tag does not opt into full viewport fitting, and no broad safe-area handling was found for the auth pages.
- The shared patient chrome has repeated sub-44px controls at all widths: mobile sidebar trigger `28x28`, account menu `32x32`, desktop sidebar rail `16px` wide, and some sidebar links/buttons `32px` high. These are outside the page bodies but affect every patient page.

## `/patient-dashboard` — My Files Home

Screenshots: `/tmp/patient-mobile-audit/home-360.png`, `home-375.png`, `home-414.png`, `home-768.png`, `home-1024.png`.

- No viewport horizontal scroll was detected at 360, 375, 414, 768, or 1024.
- No overlapping content was observed in the page body. The therapist card stacks cleanly at 375.
- Touch targets under 44px:
  - Patient chrome sidebar trigger `28x28`.
  - Account menu `32x32`.
  - Contact links are text-height links around `19px` high.
  - At 1024, "View files and details" measured `40px` high.
- Text truncation:
  - Only intentional chrome/a11y truncation was detected in the page body metrics; the visible home content wrapped acceptably.
- Root cause:
  - Page layout is mostly mobile-compatible. Sub-44px controls come from shared chrome/button sizing, not this page's card layout.

## `/patient-dashboard/therapist/{patientId}` — Therapist Detail

Screenshots: `/tmp/patient-mobile-audit/therapist-detail-360.png`, `therapist-detail-375.png`, `therapist-detail-414.png`, `therapist-detail-768.png`, `therapist-detail-1024.png`.

- Confirmed bug at 360/375/414: case card metadata collapses into a very narrow column and the `View` button occupies the same horizontal band, visually covering the metadata flow. At 375, "Since May 12, 2026 · 1 session" wraps as a vertical strip beside/under the button.
- No viewport horizontal scroll was detected.
- Touch targets under 44px:
  - Page breadcrumb links are text-height links.
  - Case `View` buttons are `40px` high at 1024 and visually too tight on mobile.
  - Shared chrome controls are also under target.
- Root cause:
  - `.td-case-card` remains a horizontal flex row on mobile (`public/css/filament/Patient/Pages/therapist-detail.css:47`), with `.td-case-card-main { flex: 1; min-width: 0; }` (`:68`) and `.td-case-btn { flex-shrink: 0; height: 2rem; }` (`:123`). The only mobile rule changes card basis to `100%` (`:143`) but does not change the internal row layout. Markup places the metadata and button as siblings (`resources/views/filament/patient/pages/therapist-detail.blade.php:63`), so the main column is squeezed instead of stacking above the action.

## `/patient-dashboard/case/{injuryId}` — Case Detail

Screenshots: `/tmp/patient-mobile-audit/case-detail-360.png`, `case-detail-375.png`, `case-detail-414.png`, `case-detail-768.png`, `case-detail-1024.png`.

- Confirmed bug at 360/375/414: the session-history table overflows inside `.cd-table-wrap`; action icons are partially clipped on the right edge at 375 and are not obviously reachable. Metrics at 375 show table width `407px` inside a `341px` wrapper, with `.cd-cell-action` extending to `right: 424`.
- At 768, the table still overflows inside its wrapper: metrics show table width `592px` inside a `462px` wrapper after accounting for the sidebar/content area.
- No document-level horizontal scroll was detected because the overflow is trapped inside `.cd-table-wrap`.
- Touch targets under 44px:
  - Session action icons are `32x32`.
  - Breadcrumb links are text-height.
  - Shared chrome controls are under target.
- Text truncation:
  - `.cd-table-wrap` content is horizontally scrollable/truncated without visible affordance.
- Root cause:
  - `.cd-table-wrap` uses raw `overflow-x: auto` (`public/css/filament/Patient/Pages/case-detail.css:119`) and the table keeps nowrap cells (`:138`, `:149`). The action column has a fixed `112px` width (`:170`) and three `32x32` icon buttons (`:181`). The Blade renders all columns plus the action group as a normal table row (`resources/views/filament/patient/pages/case-detail.blade.php:105`, `:129`), so the actions scroll/clamp with the rest of the table instead of remaining visible.

## `/patient-dashboard/view/case/{injuryId}` — Inline Case PDF Viewer

Screenshots: `/tmp/patient-mobile-audit/case-pdf-view-360.png`, `case-pdf-view-375.png`, `case-pdf-view-414.png`, `case-pdf-view-768.png`, `case-pdf-view-1024.png`.

- The encrypted case-view URL returned the app's `403 Forbidden` page for the existing demo case. This may be a route/data/permission issue rather than a responsive issue, but it blocks verification of the inline case PDF view.
- The 403 page itself did not horizontally overflow at tested widths.
- Touch targets under 44px:
  - "Go to your dashboard" measured `43px` high at 360/375.
  - "Sign out" measured `38px` high.
- Viewport meta on the 403 page is `width=device-width, initial-scale=1.0`, no `viewport-fit=cover`.

## `/patient-dashboard/view/session/{sessionId}` — Inline Session PDF Viewer

Screenshots: `/tmp/patient-mobile-audit/session-pdf-view-360.png`, `session-pdf-view-375.png`, `session-pdf-view-414.png`, `session-pdf-view-768.png`, `session-pdf-view-1024.png`.

- The session PDF renders in Chromium's built-in PDF viewer, not the app shell. No app viewport meta is present because this is a raw `application/pdf` response.
- At 375, the browser PDF viewer shows a desktop-style PDF toolbar and a large dark canvas; the actual PDF page is zoomed/positioned to the right with substantial horizontal canvas. This is browser/PDF-viewer behavior, not app CSS.
- No app-controlled touch targets or safe-area CSS are present on this surface.

## `/patient-dashboard/profile`

Screenshots: `/tmp/patient-mobile-audit/profile-360.png`, `profile-375.png`, `profile-414.png`, `profile-768.png`, `profile-1024.png`.

- No viewport horizontal scroll was detected at tested widths.
- No visible overlap/collapse was observed in the profile form at 375; phone prefix/input stack is stable.
- Touch targets under 44px:
  - Most form controls measure `40px` high on mobile, including text inputs, selects, country dropdown triggers, and password fields.
  - Shared chrome controls are under target.
- Text truncation:
  - Only screen-reader/chrome truncation was detected by the script; visible profile content wraps acceptably.
- Root cause:
  - Profile fields use `.pt-input` at 40px high in the page stylesheet, and the page does not add a mobile-specific minimum height override.

## `/patient-dashboard/notifications`

Screenshots: `/tmp/patient-mobile-audit/notifications-360.png`, `notifications-375.png`, `notifications-414.png`, `notifications-768.png`, `notifications-1024.png`.

- Confirmed bug at 360/375/414: notification rows are cramped. Subjects and previews truncate mid-content with a visible separator/dangling dash. At 375 examples include "Session completed —", "Exercise plan assigned —", "Reports access appr… —", and preview snippets collapsed to tiny widths.
- The issue persists at 768 and 1024 for some rows because the notification item uses a single-row grid that allocates narrow subject/preview columns.
- No document-level horizontal scroll was detected.
- Touch targets under 44px:
  - "Mark all as read" is `34px` high.
  - Filter chips range from `32px` to `35px` high.
  - Notification checkboxes are native small checkbox controls inside tight row spacing.
  - Shared chrome controls are under target.
- Text truncation:
  - Metrics at 375 show `.notif-item__preview` widths as low as `5px`/`47px` while scroll widths range `305px` to `391px`.
  - Multiple `.notif-item__subject` elements overflow their allocated width.
- Root cause:
  - Notification item markup renders subject, separator, and preview inline in `.notif-item__main` (`resources/views/filament/shared/pages/partials/notification-item.blade.php:72`). The CSS uses compact filter chip padding/heights (`public/css/filament/shared/notifications.css:197`, `:208`) and older filter/tab styles at `36px` high (`:413`). There is no mobile rule to wrap notification subject/preview into multiple lines or hide the separator when preview is clipped.

## `/login`

Screenshots: `/tmp/patient-mobile-audit/login-360.png`, `login-375.png`, `login-414.png`, `login-768.png`, `login-1024.png`.

- No document-level horizontal scroll was detected.
- Visual layout is centered and generally stable at 360/375/414.
- Touch targets under 44px:
  - Back-to-home link is `33px` high on mobile.
  - Email/password inputs are `42px` high.
  - Password visibility toggle is `32x32`.
  - Forgot-password and footer contact links are text-height.
  - Sign-in button is `42px` high.
- Text/overflow:
  - The Cloudflare Turnstile dummy widget can slightly exceed the card inner width at 360, but it did not create document-level horizontal scroll in the captured state.
- Root cause:
  - Auth CSS sizes core inputs/buttons below 44px and the viewport meta lacks `viewport-fit=cover`.

## `/activate/{token}`

Screenshots: none; no plaintext token available without creating activation data.

- Source inspection shows the activation page shares `public/css/login.css` and uses the same viewport meta as login (`resources/views/auth/activate.blade.php:5`).
- Expected touch-target risks mirror login: auth inputs/buttons are styled below 44px in the shared stylesheet, and the page has no `viewport-fit=cover`.
- The form includes the Turnstile widget, so the same narrow-widget risk applies.

## Summary Of Confirmed Fix Targets For Phase 2

- Rebuild Therapist Detail case cards so mobile internal layout stacks metadata and action predictably; make the action at least 44px high.
- Replace Case Detail mobile table behavior with a mobile card/list or pinned-action responsive pattern. The session action icons must remain visible and be at least 44px.
- Rework Notifications mobile rows so subject/preview wrap or have a clear expansion affordance, and avoid showing separators when preview is hidden/clipped. Increase filter chips, mark-all button, checkboxes, and row controls to 44px minimum.
- Add/confirm `viewport-fit=cover` and safe-area handling for patient/auth surfaces.
- Audit shared patient chrome touch targets because the sidebar trigger/account menu/sidebar items are below the requested 44px minimum across all pages.
