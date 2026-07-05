<?php

declare(strict_types=1);

use App\Core\Filament\TheraLinkUiAvatarsProvider;
use App\Domains\Users\Models\User;
use Filament\Facades\Filament;

it('builds admin topbar avatars with the admin primary blue background', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $user = User::factory()->admin()->create([
        'first_name' => 'Pat',
        'last_name' => 'Demo',
        'middle_name' => null,
    ]);

    $url = app(TheraLinkUiAvatarsProvider::class)->get($user);

    expect($url)
        ->toContain('name=P+D')
        ->toContain('color=FFFFFF')
        ->toContain('background=3E6AB3');
});

it('builds physio topbar avatars with the physio primary blue background', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('physio'));

    $user = User::factory()->therapist()->create([
        'first_name' => 'Physio',
        'last_name' => 'Demo',
        'middle_name' => null,
    ]);

    $url = app(TheraLinkUiAvatarsProvider::class)->get($user);

    expect($url)
        ->toContain('name=P+D')
        ->toContain('color=FFFFFF')
        ->toContain('background=207Fbf');
});
