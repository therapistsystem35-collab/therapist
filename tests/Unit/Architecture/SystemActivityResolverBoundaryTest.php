<?php

declare(strict_types=1);

it('keeps system activity entity matching behind domain resolver adapters', function (): void {
    $coreFiles = [
        app_path('Core/Audit/Presentation/ActivityResolutionContext.php'),
        app_path('Core/Audit/Presentation/ActivityEntityResolverRegistry.php'),
        app_path('Core/Audit/Presentation/ActivityPresenterRegistry.php'),
        app_path('Core/Audit/Services/SystemActivityAdminService.php'),
    ];

    foreach ($coreFiles as $file) {
        expect((string) file_get_contents($file))
            ->not->toContain('App\\Domains\\')
            ->not->toMatch('/App\\\\Domains\\\\[^\s\'\"]+\\\\Models\\\\/');
    }

    foreach (['Users', 'Patients', 'Therapists', 'Injuries', 'Appointments', 'Subscriptions'] as $domain) {
        expect(glob(app_path("Domains/{$domain}/Audit/*ActivityEntityResolver.php")) ?: [])->not->toBeEmpty()
            ->and(glob(app_path("Domains/{$domain}/Providers/*ServiceProvider.php")) ?: [])->not->toBeEmpty();
    }
});
