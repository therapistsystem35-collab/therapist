<?php

declare(strict_types=1);

use App\Domains\Users\Models\User;

it('renders the 419 error page with static errors css', function () {
    $html = view('errors.419')->render();

    expect($html)
        ->toContain('css/errors.css')
        ->toContain('419')
        ->toContain('Page Expired')
        ->toContain('error-card');
});

it('renders all custom error pages with errors css', function (string $view) {
    $html = view($view)->render();

    expect($html)->toContain('css/errors.css');
})->with([
    'errors.401',
    'errors.402',
    'errors.403',
    'errors.404',
    'errors.419',
    'errors.429',
    'errors.500',
    'errors.503',
]);

it('renders the 500 page with a direct login escape for guests', function () {
    $html = view('errors.500')->render();

    expect($html)
        ->toContain('Go Back to Login')
        ->toContain('href="'.url('/login').'"')
        ->toContain('Try Again')
        ->toContain('retry=')
        ->not->toContain('action="'.route('logout').'"');
});

it('renders the 500 page with a logout escape for authenticated users', function () {
    $this->actingAs(User::factory()->make());

    $html = view('errors.500')->render();

    expect($html)
        ->toContain('Go Back to Login')
        ->toContain('method="POST"')
        ->toContain('action="'.route('logout').'"')
        ->toContain('Try Again')
        ->toContain('retry=');
});
