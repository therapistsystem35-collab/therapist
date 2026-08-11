# Recon: Favicon Missing On Some Admin Pages

Date: 2026-08-11

Scope respected: read-only diagnosis of the codebase. No application code was changed. No commits or pushes were made.

## 1. Where favicon is configured

### Panel-level / global admin-panel path

- [app/Providers/Filament/AdminPanelProvider.php](/home/user/myproject/app/Providers/Filament/AdminPanelProvider.php#L40) sets the admin panel favicon globally with `->favicon('/Images/icon.png')`.
- [resources/views/vendor/filament-panels/components/layout/base.blade.php](/home/user/myproject/resources/views/vendor/filament-panels/components/layout/base.blade.php#L25) renders that panel favicon into the shared Filament base layout head:

```blade
@if ($favicon = filament()->getFavicon())
    <link rel="icon" href="{{ $favicon }}" />
@endif
```

### Other favicon declarations found in the repo

- [app/Providers/Filament/PatientPanelProvider.php](/home/user/myproject/app/Providers/Filament/PatientPanelProvider.php#L40) also sets `->favicon('/Images/icon.png')`.
- [app/Providers/Filament/PhysioPanelProvider.php](/home/user/myproject/app/Providers/Filament/PhysioPanelProvider.php#L43) also sets `->favicon('/Images/icon.png')`.
- [resources/views/public/home.blade.php](/home/user/myproject/resources/views/public/home.blade.php#L21) sets public-site favicon links.
- [resources/views/public/home.blade.php](/home/user/myproject/resources/views/public/home.blade.php#L22) sets public-site SVG favicon.
- [resources/views/partials/head.blade.php](/home/user/myproject/resources/views/partials/head.blade.php#L6) sets `/favicon.ico`.
- [resources/views/partials/head.blade.php](/home/user/myproject/resources/views/partials/head.blade.php#L7) sets `/favicon.svg`.
- [resources/views/errors/layout.blade.php](/home/user/myproject/resources/views/errors/layout.blade.php#L6) sets `/favicon.ico`.
- [resources/views/errors/layout.blade.php](/home/user/myproject/resources/views/errors/layout.blade.php#L7) sets `/favicon.svg`.
- [resources/views/welcome.blade.php](/home/user/myproject/resources/views/welcome.blade.php#L9) sets `/favicon.ico`.
- [resources/views/welcome.blade.php](/home/user/myproject/resources/views/welcome.blade.php#L10) sets `/favicon.svg`.

## 2. Is favicon set once globally or per-view?

For the admin panel, it is set once globally at panel level in [app/Providers/Filament/AdminPanelProvider.php](/home/user/myproject/app/Providers/Filament/AdminPanelProvider.php#L40), then injected by the shared Filament panel base layout in [resources/views/vendor/filament-panels/components/layout/base.blade.php](/home/user/myproject/resources/views/vendor/filament-panels/components/layout/base.blade.php#L25).

There is no admin-page-specific `<link rel="icon">` in `resources/views/filament/admin/pages/*`.

## 3. Page classes behind the affected and working pages

### Working page

- Dashboard: [app/Filament/Admin/Pages/Dashboard.php](/home/user/myproject/app/Filament/Admin/Pages/Dashboard.php#L19)
  - Extends `Filament\Pages\Page`
  - Uses view [resources/views/filament/admin/pages/dashboard.blade.php](/home/user/myproject/resources/views/filament/admin/pages/dashboard.blade.php#L9)
  - Custom route path override: [app/Filament/Admin/Pages/Dashboard.php](/home/user/myproject/app/Filament/Admin/Pages/Dashboard.php#L45)
  - No custom layout property or layout override found

### Broken pages observed

- Contact Submissions: [app/Filament/Admin/Pages/ContactSubmissions.php](/home/user/myproject/app/Filament/Admin/Pages/ContactSubmissions.php#L21)
  - Extends `Filament\Pages\Page`
  - Uses view [resources/views/filament/admin/pages/contact-submissions.blade.php](/home/user/myproject/resources/views/filament/admin/pages/contact-submissions.blade.php#L1)
  - No custom layout property or layout override found
  - Adds a page stylesheet via `@push('styles')`: [resources/views/filament/admin/pages/contact-submissions.blade.php](/home/user/myproject/resources/views/filament/admin/pages/contact-submissions.blade.php#L2)

- Settings: [app/Filament/Admin/Pages/SystemSettings.php](/home/user/myproject/app/Filament/Admin/Pages/SystemSettings.php#L35)
  - Extends `Filament\Pages\Page`
  - Uses view [resources/views/filament/admin/pages/settings.blade.php](/home/user/myproject/resources/views/filament/admin/pages/settings.blade.php#L1)
  - Custom slug only: [app/Filament/Admin/Pages/SystemSettings.php](/home/user/myproject/app/Filament/Admin/Pages/SystemSettings.php#L37)
  - No custom layout property or layout override found

## 4. What the broken pages share

What they share with each other:

- Both are standard Filament admin `Page` classes, not separate Blade layouts.
- Both render through the same shared Filament panel base layout.
- Neither page class overrides layout selection.

What they do **not** share with Dashboard:

- They are non-root admin routes, while Dashboard is the panel root route `/admin-dashboard` via [app/Filament/Admin/Pages/Dashboard.php](/home/user/myproject/app/Filament/Admin/Pages/Dashboard.php#L45).
- In this panel, SPA mode is enabled globally via [app/Providers/Filament/AdminPanelProvider.php](/home/user/myproject/app/Providers/Filament/AdminPanelProvider.php#L96).
- Filament generates in-panel links with `wire:navigate` when SPA mode is on via [vendor/filament/support/src/helpers.php](/home/user/myproject/vendor/filament/support/src/helpers.php#L147).

That makes the strongest shared factor not a different server-side layout, but SPA navigation behavior on non-root in-panel pages.

## 5. Conditional favicon logic check

No conditional favicon logic was found in the admin panel code.

- No condition on panel id, route name, or page class around the favicon in [resources/views/vendor/filament-panels/components/layout/base.blade.php](/home/user/myproject/resources/views/vendor/filament-panels/components/layout/base.blade.php#L25).
- No conditional `->favicon()` logic in [app/Providers/Filament/AdminPanelProvider.php](/home/user/myproject/app/Providers/Filament/AdminPanelProvider.php#L40).
- No admin-page view-level `<link rel="icon">` overrides found in `resources/views/filament/admin/pages/*`.

## 6. `<head>` diff: working vs broken

### Runtime capture status

I attempted to do the required rendered-HTML fetch from inside Docker, but this environment blocks `docker compose exec` with:

```text
cannot join mount namespace of pid 1: Operation not permitted
```

Because of that, I could not produce a container-captured HTTP source diff for `/admin-dashboard` and `/admin-dashboard/contact-submissions`.

### Exact code-path head diff from the shared layout

Based on the actual shared layout and page views, the server-rendered head path is the same for all three pages:

- Shared admin panel base head comes from [resources/views/vendor/filament-panels/components/layout/base.blade.php](/home/user/myproject/resources/views/vendor/filament-panels/components/layout/base.blade.php#L18)
- Shared admin styles hook comes from [resources/views/filament/admin/styles.blade.php](/home/user/myproject/resources/views/filament/admin/styles.blade.php#L1)
- Panel favicon is always injected from [app/Providers/Filament/AdminPanelProvider.php](/home/user/myproject/app/Providers/Filament/AdminPanelProvider.php#L40)

Code-level diff between full server renders:

```diff
--- /admin-dashboard (Dashboard)
+++ /admin-dashboard/contact-submissions (Contact Submissions)
 <head>
   ...same HEAD_START hooks...
   <meta charset="utf-8" />
   <meta name="csrf-token" content="..." />
   <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
   <link rel="icon" href="/Images/icon.png" />
-  <title>Admin Dashboard - TheraLink</title>
+  <title>Contact Submissions - TheraLink</title>
   ...same shared admin styles from filament.admin.styles...
+  <link href="/css/filament/Admin/Pages/contact-submissions.css?v=..." rel="stylesheet">
   ...same scripts/theme hooks...
 </head>
```

Code-level diff between full server renders:

```diff
--- /admin-dashboard (Dashboard)
+++ /admin-dashboard/settings (Settings)
 <head>
   ...same HEAD_START hooks...
   <meta charset="utf-8" />
   <meta name="csrf-token" content="..." />
   <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
   <link rel="icon" href="/Images/icon.png" />
-  <title>Admin Dashboard - TheraLink</title>
+  <title>Settings - TheraLink</title>
   ...same shared admin styles from filament.admin.styles...
   ...same scripts/theme hooks...
 </head>
```

Interpretation: in the server-rendered layout path, the favicon link should be present on Dashboard, Contact Submissions, and Settings alike.

## 7. Root cause hypothesis

### 1. Most likely: favicon is dropped during Filament/Livewire SPA navigation, not omitted by the server-side layout

Evidence:

- Admin panel SPA mode is enabled globally in [app/Providers/Filament/AdminPanelProvider.php](/home/user/myproject/app/Providers/Filament/AdminPanelProvider.php#L96).
- Filament generates in-panel links with `wire:navigate` in SPA mode via [vendor/filament/support/src/helpers.php](/home/user/myproject/vendor/filament/support/src/helpers.php#L147).
- Livewire’s head merge only treats stylesheets, `<style>`, and `<script>` as preserved head assets in [vendor/livewire/livewire/dist/livewire.js](/home/user/myproject/vendor/livewire/livewire/dist/livewire.js#L8731).
- A favicon link is `rel="icon"`, not `rel="stylesheet"`, so it does not qualify as an asset under that logic.
- During SPA head merge, non-assets in the current head are removed via [vendor/livewire/livewire/dist/livewire.js](/home/user/myproject/vendor/livewire/livewire/dist/livewire.js#L8683).

This is the strongest explanation for “present on some admin pages, missing on others” inside the same panel despite a single global favicon configuration.

### 2. Less likely: a page-specific layout/head override on Contact Submissions or Settings

Evidence against:

- Both pages extend the same `Filament\Pages\Page` base class as Dashboard.
- Both pages use standard `<x-filament::page>` views.
- No custom layout property, layout method, or alternate head partial was found for either page.

### 3. Less likely: the global favicon config is absent or inconsistent

Evidence against:

- The admin panel has one clear global favicon definition in [app/Providers/Filament/AdminPanelProvider.php](/home/user/myproject/app/Providers/Filament/AdminPanelProvider.php#L40).
- The shared Filament admin layout always renders it in [resources/views/vendor/filament-panels/components/layout/base.blade.php](/home/user/myproject/resources/views/vendor/filament-panels/components/layout/base.blade.php#L25).

## 8. Conclusion

The codebase does not support a page/layout-specific favicon omission for Contact Submissions or Settings on full server render. The strongest root-cause hypothesis is SPA navigation head-merging behavior: the favicon is globally configured and initially rendered, but Livewire navigation does not preserve `rel="icon"` as a tracked head asset, so it can disappear after in-panel navigation even though the next page still uses the same shared layout.

## STOP

STOP. Do not proceed to any fix until Najdi reviews and confirms the root cause hypothesis above.
