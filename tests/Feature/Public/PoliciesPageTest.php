<?php

declare(strict_types=1);

it('renders the policies page with essential privacy and terms content', function (): void {
    $response = $this->get('/policies');

    $response
        ->assertOk()
        ->assertSee('<title>Policies &amp; Legal | TheraLink</title>', false)
        ->assertSee('What data we collect')
        ->assertSee('Who can see your data')
        ->assertSee('Frankfurt, Germany')
        ->assertSee('Cloudflare R2')
        ->assertSee('Rules for using TheraLink')
        ->assertSee('TheraLink accounts are created by invitation')
        ->assertSee('governed by the laws of')
        ->assertSee('Lebanon');
});

it('states essential privacy boundaries while clearly marking legal draft status', function (): void {
    $response = $this->get('/policies');

    $response
        ->assertOk()
        ->assertSee('does not sell personal information to advertisers')
        ->assertSee('Other patients, other physiotherapists')
        ->assertSee('Guardian and minor accounts')
        ->assertDontSee('Protected Health Information')
        ->assertDontSee('HIPAA')
        ->assertDontSee('GDPR compliant')
        ->assertSee('DRAFT', false)
        ->assertSee('[PLACEHOLDER', false);

    expect(str_contains($response->getContent(), '>PHI<'))->toBeFalse();
});

it('documents invite-only access and clinical ownership in the terms', function (): void {
    $this->get('/policies')
        ->assertOk()
        ->assertSee('there is no public sign-up')
        ->assertSee('belong to the physiotherapist and clinic')
        ->assertSee('TheraLink is not liable for medical decisions')
        ->assertSee('suspend or deactivate accounts for abuse, non-payment, security risk');
});

it('lists the essential third-party providers', function (): void {
    $this->get('/policies')
        ->assertOk()
        ->assertSee('Fly.io')
        ->assertSee('Cloudflare R2')
        ->assertSee('Twilio')
        ->assertSee('Mailtrap')
        ->assertDontSee('LogBull deployment')
        ->assertDontSee('Stripe')
        ->assertDontSee('Google Analytics');
});

it('exposes the trimmed keyboard-addressable legal document structure', function (): void {
    $response = $this->get('/policies');
    $content = $response->getContent();

    $response
        ->assertOk()
        ->assertSee('href="#main-content"', false)
        ->assertSee('aria-label="Policies table of contents"', false)
        ->assertSee('id="information-we-collect"', false)
        ->assertSee('id="who-can-see-it"', false)
        ->assertSee('id="data-storage"', false)
        ->assertSee('id="third-parties"', false)
        ->assertSee('id="cookies"', false)
        ->assertSee('id="children-guardians"', false)
        ->assertSee('id="policy-contact"', false)
        ->assertSee('id="terms-of-service"', false)
        ->assertDontSee('id="overview"', false)
        ->assertDontSee('id="changes"', false);

    expect(substr_count($content, '<h1'))->toBe(1);
});
