<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Testing\FakeRenderer;
use Illuminate\Support\Facades\Route;

/*
| /_dev/mail/{template} and /_dev/print/{template} (8-react-only-frontend-plan.md S4.5): local only,
| rendered with the template's registry fixture.
*/

function previewRenderer(): FakeRenderer
{
    /** @var FakeRenderer */
    return app(IRenderer::class);
}

function loadDevRoutes(): void
{
    Route::middleware('web')->group(base_path('routes/dev.php'));
    app('router')->getRoutes()->refreshNameLookups();
}

it('does not exist outside the local environment', function (): void {
    expect(app()->isLocal())->toBeFalse()
        ->and(Route::has('dev.mail-preview'))->toBeFalse()
        ->and(Route::has('dev.print-preview'))->toBeFalse();

    $this->get('/_dev/mail/welcome')->assertNotFound();
    $this->get('/_dev/print/case-report')->assertNotFound();
});

it('renders a mail template with its fixture props', function (): void {
    loadDevRoutes();
    previewRenderer()->withFixture('mail', 'welcome', ['name' => 'Rana']);

    $html = $this->get('/_dev/mail/welcome')->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
    expect($html->getContent())->toBe(FakeRenderer::payload('welcome', ['name' => 'Rana'], 'en'));

    $this->get('/_dev/mail/welcome?part=text&locale=ar')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('"dir":"rtl"', false);

    $this->get('/_dev/mail/welcome?part=subject')->assertOk()->assertSeeText('fake:welcome');
});

it('prints a print template with its fixture props', function (): void {
    loadDevRoutes();
    previewRenderer()->withFixture('pdf', 'case-report', ['title' => 'Case report']);

    $response = $this->get('/_dev/print/case-report?locale=ar')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($response->getContent())->toStartWith('%PDF-FAKE')->toContain('"locale":"ar"');
    previewRenderer()->assertRendered('case-report', fn (array $props): bool => $props === ['title' => 'Case report'], 'pdf');
});

it('answers 404 for an unknown template and 503 when the renderer is down', function (): void {
    loadDevRoutes();

    $this->get('/_dev/mail/nope')->assertNotFound();
    $this->get('/_dev/print/nope')->assertNotFound();

    previewRenderer()->withFixture('mail', 'welcome', [])->down();
    $this->get('/_dev/mail/welcome')->assertStatus(503);
});
