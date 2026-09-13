<?php

declare(strict_types=1);

use App\Domains\PublicIntake\Submissions\Support\WaitingListVisibility;
use App\Domains\Settings\Services\AdminSettingService;

it('is open when the admin setting is enabled', function (): void {
    $settings = app(AdminSettingService::class)->getOrCreate();
    $settings->forceFill(['waiting_list_enabled' => true])->save();

    expect(app(WaitingListVisibility::class)->isOpen())->toBeTrue();
});

it('is closed when the admin setting is disabled', function (): void {
    $settings = app(AdminSettingService::class)->getOrCreate();
    $settings->forceFill(['waiting_list_enabled' => false])->save();

    expect(app(WaitingListVisibility::class)->isOpen())->toBeFalse();
});
