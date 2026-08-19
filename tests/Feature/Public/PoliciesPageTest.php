<?php

declare(strict_types=1);

it('renders the policies page with the at-a-glance summary', function (): void {
    $response = $this->get('/policies');

    $response
        ->assertOk()
        ->assertSee('<title>Policies &amp; Legal | TheraLink</title>', false)
        ->assertSee('The commitments that matter most.')
        ->assertSee('What we collect')
        ->assertSee('How records are protected')
        ->assertSee('Software, not a provider')
        ->assertSee('Privacy questions')
        ->assertSee(config('contact.to_email'))
        ->assertSee('Questions about these policies?');
});

it('does not render the long-form legal document sections', function (): void {
    $this->get('/policies')
        ->assertOk()
        ->assertDontSee('Document guide')
        ->assertDontSee('What data we collect')
        ->assertDontSee('Rules for using TheraLink')
        ->assertDontSee('Policies table of contents')
        ->assertDontSee('id="terms-of-service"', false)
        ->assertDontSee('id="information-we-collect"', false);
});

it('exposes a single page heading and contact actions', function (): void {
    $response = $this->get('/policies');
    $content = $response->getContent();

    $response
        ->assertOk()
        ->assertSee('Contact Us')
        ->assertSee('Back to Home');

    expect(substr_count($content, '<h1'))->toBe(1);
});
