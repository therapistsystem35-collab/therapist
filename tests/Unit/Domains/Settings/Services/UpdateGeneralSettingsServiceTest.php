<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\AdminSettingService;
use Illuminate\Support\Facades\DB;

it('updates general settings in the database', function () {
    $dto = new UpdateGeneralSettingsDTO(
        maintenanceMode: true,
        plansPurchaseEnabled: false,
        waitingListEnabled: false,
        whatsappRemindersEnabled: false,
        loginTurnstileEnabled: false,
    );

    $settings = app(AdminSettingService::class)->updateGeneral($dto);

    expect($settings)->toBeInstanceOf(AdminSetting::class)
        ->and($settings->maintenance_mode)->toBeTrue()
        ->and($settings->plans_purchase_enabled)->toBeFalse()
        ->and($settings->waiting_list_enabled)->toBeFalse()
        ->and($settings->whatsapp_reminders_enabled)->toBeFalse();

    expect(DB::table('admin_settings')->where('id', $settings->id)->value('maintenance_mode'))
        ->toBeTruthy();
    expect((bool) DB::table('admin_settings')->where('id', $settings->id)->value('plans_purchase_enabled'))
        ->toBeFalse();
    expect((bool) DB::table('admin_settings')->where('id', $settings->id)->value('waiting_list_enabled'))
        ->toBeFalse();
    expect((bool) DB::table('admin_settings')->where('id', $settings->id)->value('whatsapp_reminders_enabled'))
        ->toBeFalse();
});

it('creates default admin settings row when none exists', function () {
    expect(DB::table('admin_settings')->count())->toBe(0);

    $dto = new UpdateGeneralSettingsDTO(
        maintenanceMode: false,
        plansPurchaseEnabled: true,
        waitingListEnabled: true,
        whatsappRemindersEnabled: true,
        loginTurnstileEnabled: true,
    );

    app(AdminSettingService::class)->updateGeneral($dto);

    expect(DB::table('admin_settings')->count())->toBe(1);
});

it('returns an AdminSetting model instance', function () {
    $dto = new UpdateGeneralSettingsDTO(
        maintenanceMode: false,
        plansPurchaseEnabled: true,
        waitingListEnabled: true,
        whatsappRemindersEnabled: true,
        loginTurnstileEnabled: true,
    );

    expect(app(AdminSettingService::class)->updateGeneral($dto))->toBeInstanceOf(AdminSetting::class);
});

it('audits plans purchase enabled changes through settings updated diff', function () {
    $action = app(AdminSettingService::class);

    $action->updateGeneral(new UpdateGeneralSettingsDTO(
        maintenanceMode: false,
        plansPurchaseEnabled: true,
        waitingListEnabled: true,
        whatsappRemindersEnabled: true,
        loginTurnstileEnabled: true,
    ));

    expect(AuditLog::query()->where('action', 'settings.updated')->exists())->toBeFalse();

    $action->updateGeneral(new UpdateGeneralSettingsDTO(
        maintenanceMode: false,
        plansPurchaseEnabled: false,
        waitingListEnabled: false,
        whatsappRemindersEnabled: false,
        loginTurnstileEnabled: false,
    ));

    $audit = AuditLog::query()->where('action', 'settings.updated')->sole();

    expect($audit->new_values)->toMatchArray([
        'plans_purchase_enabled' => [
            'old' => true,
            'new' => false,
        ],
        'waiting_list_enabled' => [
            'old' => true,
            'new' => false,
        ],
        'whatsapp_reminders_enabled' => [
            'old' => true,
            'new' => false,
        ],
    ]);
});
