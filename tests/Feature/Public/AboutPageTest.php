<?php

declare(strict_types=1);

it('presents the complete connected-care story with physiotherapy-first availability', function (): void {
    $response = $this->get('/about')
        ->assertOk()
        ->assertSee('About TheraLink | Physiotherapy Practice Management Software')
        ->assertSee('Care works better when everything stays connected.')
        ->assertSee('Important care should not depend on scattered paper and disconnected tools.')
        ->assertSee('The essentials of a practice, organized around continuous care.')
        ->assertSee('Technology should strengthen the care relationship—not stand between it.')
        ->assertSee('The first available clinical module is physiotherapy.')
        ->assertSee('Additional therapy disciplines will be introduced through dedicated modules as the platform develops.')
        ->assertSee('Want to learn more about TheraLink?');

    expect(substr_count($response->getContent(), '<h1'))->toBe(1);
});

it('marks About Us as the current shared navigation destination', function (): void {
    $html = $this->get('/about')->assertOk()->getContent();

    expect($html)->toMatch('/<a[^>]+href="[^"]*\/about"[^>]+aria-current="page"[^>]*>About Us<\/a>/');
});

it('keeps unsupported phase-one claims off the About page', function (): void {
    $this->get('/about')
        ->assertOk()
        ->assertDontSee('secure live messaging', false)
        ->assertDontSee('online patient booking', false)
        ->assertDontSee('online payments', false)
        ->assertDontSee('AI clinical advice', false)
        ->assertDontSee('HIPAA-compliant', false)
        ->assertDontSee('GDPR-certified', false)
        ->assertDontSee('end-to-end encrypted', false)
        ->assertDontSee('all disciplines are available', false)
        ->assertDontSee('Register')
        ->assertDontSee('Create account');
});
