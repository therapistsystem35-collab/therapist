<?php

declare(strict_types=1);

it('presents the complete connected-care story with physiotherapy-first availability', function (): void {
    $response = $this->get('/en/about')
        ->assertOk()
        ->assertSee(__('marketing.about.meta_title'), false)
        ->assertSee(__('marketing.about.hero_heading'))
        ->assertSee(__('marketing.about.hero_lead'))
        ->assertSee(__('marketing.about.capabilities_heading'))
        ->assertSee(__('marketing.about.trust_heading'))
        ->assertSee(__('marketing.about.availability_note'))
        ->assertSee(__('marketing.about.final_heading'));

    expect(substr_count($response->getContent(), '<h1'))->toBe(1);
});

it('marks About Us as the current shared navigation destination', function (): void {
    $html = $this->get('/en/about')->assertOk()->getContent();

    expect($html)->toMatch('/<a[^>]+href="[^"]*\/en\/about"[^>]+aria-current="page"[^>]*>'.preg_quote(__('site.nav.about'), '/').'<\/a>/');
});

it('keeps unsupported phase-one claims off the About page', function (): void {
    $this->get('/en/about')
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
