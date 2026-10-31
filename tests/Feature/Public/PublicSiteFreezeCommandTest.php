<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

it('writes public freeze checksums and goldens', function (): void {
    $root = base_path('docs/[09] Sweid/react-conversion/public-freeze');
    $marker = $root.'/checksums.sha256';

    $this->artisan('public:freeze')
        ->assertSuccessful();

    expect(File::exists($marker))->toBeTrue();
    expect(File::exists($root.'/MANIFEST.md'))->toBeTrue();
    expect(File::exists($root.'/golden/en-about.html'))->toBeTrue();
    expect(File::exists($root.'/css/css__filament__public__home.css'))->toBeTrue();

    $about = File::get($root.'/golden/en-about.html');
    expect($about)->toContain('tl-about-page');
    expect($about)->not->toContain('nonce=');
});
