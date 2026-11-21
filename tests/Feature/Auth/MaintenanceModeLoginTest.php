<?php

declare(strict_types=1);

use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Auth;

function seedMaintenanceModeForFeature(bool $enabled): void
{
    $setting = AdminSetting::query()->find(1);

    if ($setting === null) {
        $setting = new AdminSetting;
        $setting->id = 1;
        $setting->fill(AdminSettingDefaults::defaults());
    }

    $setting->maintenance_mode = $enabled;
    $setting->save();

    app(IMaintenanceModeRepository::class)->forget();
}

it('shows the maintenance notice on the login page while maintenance is on', function (): void {
    seedMaintenanceModeForFeature(true);

    $this->get('/login')
        ->assertOk()
        ->assertSee(MaintenanceModeService::BLOCKED_MESSAGE, false);
});

it('lets an admin sign in during maintenance and blocks a therapist', function (): void {
    seedMaintenanceModeForFeature(true);

    $admin = User::factory()->admin()->create([
        'email' => 'admin-maint@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);
    $therapist = User::factory()->therapist()->create([
        'email' => 'therapist-maint@example.com',
        'password' => bcrypt('password'),
    ]);

    $this->post('/login', withTurnstile([
        'email' => $admin->email,
        'password' => 'password',
    ]))->assertRedirect();

    $this->assertAuthenticatedAs($admin);
    Auth::logout();

    $this->post('/login', withTurnstile([
        'email' => $therapist->email,
        'password' => 'password',
    ]))->assertSessionHasErrors(['email' => MaintenanceModeService::BLOCKED_MESSAGE]);

    $this->assertGuest();
});
