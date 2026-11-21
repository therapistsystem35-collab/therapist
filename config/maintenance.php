<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Maintenance mode allowlist
    |--------------------------------------------------------------------------
    |
    | When admin_settings.maintenance_mode is on, BlockDuringMaintenance shows the
    | maintenance page to every request except:
    |   - an active, not deleted admin (any route, including /livewire/update);
    |   - a route whose name matches open_routes;
    |   - a path that matches open_paths (for unnamed routes).
    |
    | Patterns use Str::is (* wildcard). Code defaults only, no env keys.
    | Routes outside the web group (/up, the Meta webhook, /map and /contact
    | appointment links) never reach the middleware and stay open regardless.
    |
    */

    'open_routes' => [
        // Login, 2FA challenge and password recovery: admin must be able to sign in.
        // Non-admins are refused at the credential check (MaintenanceModeService::allowsUser).
        'login',
        'login.store',
        'logout',
        'two-factor.login',
        'two-factor.login.store',
        'password.request',
        'password.email',
        'password.otp.*',
        'password.reset',
        'password.update',
        'csrf-token',
        'csp.violation-report',

        // Payments already in progress finish; external callbacks keep working.
        'whish.*',
        'webhooks.*',
        'appointment-links.*',

        // Public marketing site stays open.
        'public.home',
        'about',
        'policies',
        'contact.show',
        'contact.store',
        'blog.index',
        'blog.feed',
        'blog.category',
        'blog.show',
        'blog.media',
        'sitemap',
        'llms',
        'waiting-list.store',
        'filament.public.*',
    ],

    'open_paths' => [
        'up',
        'livewire/livewire.js',
        'livewire/livewire.min.js.map',

        // Unnamed public redirects to the localized site (routes/web.php ResolvePublicLocale group).
        '/',
        'home',
        'about',
        'contact',
        'policies',
        'blog',
        'blog/*',
    ],

];
