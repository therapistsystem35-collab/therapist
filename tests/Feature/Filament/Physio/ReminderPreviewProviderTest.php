<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsRemindersTab;
use Livewire\Livewire;

/**
 * The reminder preview shows what the bound provider sends: the Twilio Content Templates until the
 * Meta cutover, then the bilingual Meta template with its buttons.
 */
function reminderPreviewTherapist(string $locationPhone = '01 234 567'): User
{
    $user = User::factory()->therapist()->create(['phone' => '+96170999999']);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
    assignTherapistPlanFeatures($user, SubscriptionPlanFeatureCatalog::basicFeatures());
    TherapistLocation::factory()->create([
        'therapist_profile_id' => $profile->id,
        'name' => 'Hamra',
        'address' => 'Hamra Street, Beirut',
        'phone' => $locationPhone,
        'maps_url' => 'https://maps.app.goo.gl/abc123',
        'is_default' => true,
    ]);

    return $user;
}

it('shows the Twilio reminder under twilio, with the map link in the location line', function (): void {
    config(['services.whatsapp_provider' => 'twilio']);
    $this->actingAs(reminderPreviewTherapist());

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->assertOk()
        ->assertSet('previewReminderLocationLine', 'Hamra Street, Beirut — https://maps.app.goo.gl/abc123')
        ->assertSeeHtml("x-show=\"lang === 'en'\"")
        ->assertDontSeeHtml('data-preview-message')
        ->assertDontSeeHtml('data-preview-button');
});

it('shows the bilingual Meta reminder with its buttons under meta, with the address only', function (): void {
    config(['services.whatsapp_provider' => 'meta']);
    $this->actingAs(reminderPreviewTherapist());

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->assertOk()
        ->assertSet('previewReminderLocationLine', 'Hamra Street, Beirut')
        ->assertSeeHtml('data-preview-message')
        ->assertSeeHtml('data-preview-button="map"')
        ->assertSeeHtml('data-preview-button="contact"')
        ->assertSeeHtml('sampleAppointmentDateAr');
});

it('falls back to the therapist phone in the Meta preview only', function (): void {
    config(['services.whatsapp_provider' => 'twilio']);
    $this->actingAs(reminderPreviewTherapist(locationPhone: ''));

    Livewire::test(PhysioSettingsRemindersTab::class)->assertSet('previewReminderPhoneLine', 'Not set');

    config(['services.whatsapp_provider' => 'meta']);

    Livewire::test(PhysioSettingsRemindersTab::class)->assertSet('previewReminderPhoneLine', '+961 70 999 999');
});
