<?php

declare(strict_types=1);

use App\Domains\Settings\Actions\UpdateGeneralSettingsAction;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\Models\AdminSetting;
use Illuminate\Support\Facades\DB;

it('updates general settings in the database', function () {
    $dto = new UpdateGeneralSettingsDTO(
        timeZone: 'Asia/Beirut',
        sessionTimeout: 45,
        maintenanceMode: true,
    );

    $settings = app(UpdateGeneralSettingsAction::class)->execute($dto);

    expect($settings)->toBeInstanceOf(AdminSetting::class)
        ->and($settings->time_zone)->toBe('Asia/Beirut')
        ->and($settings->session_timeout)->toBe(45)
        ->and($settings->maintenance_mode)->toBeTrue();

    expect(DB::table('admin_settings')->where('id', $settings->id)->value('time_zone'))
        ->toBe('Asia/Beirut');
});

it('creates default admin settings row when none exists', function () {
    expect(DB::table('admin_settings')->count())->toBe(0);

    $dto = new UpdateGeneralSettingsDTO(
        timeZone: 'UTC',
        sessionTimeout: 30,
        maintenanceMode: false,
    );

    app(UpdateGeneralSettingsAction::class)->execute($dto);

    expect(DB::table('admin_settings')->count())->toBe(1);
});

it('returns an AdminSetting model instance', function () {
    $dto = new UpdateGeneralSettingsDTO(
        timeZone: 'UTC',
        sessionTimeout: 30,
        maintenanceMode: false,
    );

    expect(app(UpdateGeneralSettingsAction::class)->execute($dto))->toBeInstanceOf(AdminSetting::class);
});
