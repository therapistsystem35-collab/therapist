<?php

declare(strict_types=1);

use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function setMaintenanceForAccessTest(bool $enabled): void
{
    $setting = AdminSetting::query()->find(1) ?? tap(new AdminSetting, function (AdminSetting $row): void {
        $row->id = 1;
        $row->fill(AdminSettingDefaults::defaults());
    });

    $setting->maintenance_mode = $enabled;
    $setting->save();

    app(IMaintenanceModeRepository::class)->forget();
}

function maintenanceAccessTherapist(): User
{
    $user = User::factory()->therapist()->create();

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    return $user;
}

describe('maintenance mode on', function (): void {
    beforeEach(fn () => setMaintenanceForAccessTest(true));

    it('lets an admin open the admin dashboard and settings', function (): void {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->actingAs($admin);

        $this->get('/admin-dashboard')->assertOk();
        $this->get('/admin-dashboard/settings')->assertOk();
    });

    it('returns 503 to a logged-in therapist and keeps the session', function (): void {
        $therapist = maintenanceAccessTherapist();
        $this->actingAs($therapist);

        $this->get('/physio-dashboard')->assertStatus(503);

        $this->assertAuthenticatedAs($therapist);
    });

    it('returns JSON 503 for a therapist API call', function (): void {
        $therapist = maintenanceAccessTherapist();
        $this->actingAs($therapist);

        $this->getJson('/api/me')
            ->assertStatus(503)
            ->assertJsonPath('message', MaintenanceModeService::BLOCKED_MESSAGE);
    });

    it('keeps the public home open', function (): void {
        $this->get('/en/home')->assertOk();
    });

    it('lets an admin turn maintenance off through the settings API', function (): void {
        $admin = User::factory()->admin()->create(['is_active' => true]);
        $this->actingAs($admin);

        $this->putJson('/api/admin/settings/general', [
            'formGeneral' => [
                'maintenance_mode' => false,
                'plans_purchase_enabled' => true,
                'waiting_list_enabled' => true,
                'whatsapp_reminders_enabled' => false,
            ],
        ])->assertOk();

        expect(AdminSetting::query()->find(1)->maintenance_mode)->toBeFalse()
            ->and(app(MaintenanceModeService::class)->isOn())->toBeFalse();
    });
});

describe('maintenance mode off', function (): void {
    beforeEach(fn () => setMaintenanceForAccessTest(false));

    it('lets a therapist open the physio dashboard', function (): void {
        $therapist = maintenanceAccessTherapist();
        $this->actingAs($therapist);

        $this->get('/physio-dashboard')->assertOk();
    });
});
