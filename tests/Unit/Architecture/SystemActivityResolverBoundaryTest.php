<?php

declare(strict_types=1);

it('keeps system activity entity matching behind domain resolver adapters', function (): void {
    $app = dirname(__DIR__, 3).'/app';

    $coreFiles = [
        $app.'/Core/Audit/Presentation/ActivityResolutionContext.php',
        $app.'/Core/Audit/Presentation/ActivityEntityResolverRegistry.php',
        $app.'/Core/Audit/Presentation/ActivityPresenterRegistry.php',
        $app.'/Core/Audit/Services/SystemActivityAdminService.php',
    ];

    foreach ($coreFiles as $file) {
        expect((string) file_get_contents($file))
            ->not->toContain('App\\Domains\\')
            ->not->toMatch('/App\\\\Domains\\\\[^\s\'\"]+\\\\Models\\\\/');
    }

    foreach (['Users', 'Patients', 'Therapists', 'Injuries', 'Appointments', 'Subscriptions'] as $domain) {
        expect(glob("{$app}/Domains/{$domain}/Audit/*ActivityEntityResolver.php") ?: [])->not->toBeEmpty()
            ->and(glob("{$app}/Domains/{$domain}/Providers/*ServiceProvider.php") ?: [])->not->toBeEmpty();
    }
});
