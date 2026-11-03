<?php

declare(strict_types=1);

it('renders the policies page with the at-a-glance summary', function (): void {
    $response = $this->get('/en/policies');

    $response
        ->assertOk()
        ->assertSee('<title>'.e(__('marketing.policies.meta_title')).'</title>', false)
        ->assertSee(__('marketing.policies.glance_heading'))
        ->assertSee(__('marketing.policies.glance_1_title'))
        ->assertSee(__('marketing.policies.glance_2_title'))
        ->assertSee(__('marketing.policies.glance_3_title'))
        ->assertSee(__('marketing.policies.glance_4_title'))
        ->assertSee(config('contact.to_email'))
        ->assertSee(__('marketing.policies.contact_heading'));
});

it('does not render the long-form legal document sections', function (): void {
    $this->get('/en/policies')
        ->assertOk()
        ->assertDontSee('Document guide')
        ->assertDontSee('What data we collect')
        ->assertDontSee('Rules for using TheraLink')
        ->assertDontSee('Policies table of contents')
        ->assertDontSee('id="terms-of-service"', false)
        ->assertDontSee('id="information-we-collect"', false);
});

it('exposes a single page heading and contact actions', function (): void {
    $response = $this->get('/en/policies');
    $content = $response->getContent();

    $response
        ->assertOk()
        ->assertSee(__('site.nav.contact'))
        ->assertSee(__('site.nav.back_to_home'));

    expect(substr_count($content, '<h1'))->toBe(1);
});
