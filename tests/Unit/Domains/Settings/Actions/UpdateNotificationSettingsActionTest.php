<?php

declare(strict_types=1);

use App\Domains\Settings\Actions\UpdateNotificationSettingsAction;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Models\AdminSetting;
use Illuminate\Support\Facades\DB;

it('updates notification settings in the database', function () {
    $dto = new UpdateNotificationSettingsDTO(
        paymentReminder: true,
        expiryReminders: false,
    );

    $settings = app(UpdateNotificationSettingsAction::class)->execute($dto);

    expect($settings->payment_reminder)->toBeTrue()
        ->and($settings->expiry_reminders)->toBeFalse();

    expect((bool) DB::table('admin_settings')->where('id', $settings->id)->value('payment_reminder'))->toBeTrue();
});

it('returns an AdminSetting model instance', function () {
    $dto = new UpdateNotificationSettingsDTO(
        paymentReminder: false,
        expiryReminders: true,
    );

    expect(app(UpdateNotificationSettingsAction::class)->execute($dto))->toBeInstanceOf(AdminSetting::class);
});

it('persists both notification flags on the singleton settings row', function () {
    $dto = new UpdateNotificationSettingsDTO(
        paymentReminder: true,
        expiryReminders: true,
    );

    $settings = app(UpdateNotificationSettingsAction::class)->execute($dto);

    $row = DB::table('admin_settings')->where('id', $settings->id)->first();

    expect($row)->not->toBeNull()
        ->and((bool) $row->payment_reminder)->toBeTrue()
        ->and((bool) $row->expiry_reminders)->toBeTrue();
});
