<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsRemindersTab;
use Livewire\Livewire;

/**
 * The reminder preview shows the bilingual Meta template patients receive, with its buttons.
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

it('shows the bilingual reminder with its buttons, with the address only', function (): void {
    $this->actingAs(reminderPreviewTherapist());

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->assertOk()
        ->assertSet('previewReminderLocationLine', 'Hamra Street, Beirut')
        ->assertSeeHtml('data-preview-message')
        ->assertSeeHtml('data-preview-button="map"')
        ->assertSeeHtml('data-preview-button="contact"')
        ->assertSeeHtml('sampleAppointmentDateAr');
});

it('falls back to the therapist phone when the location has none', function (): void {
    $this->actingAs(reminderPreviewTherapist(locationPhone: ''));

    Livewire::test(PhysioSettingsRemindersTab::class)->assertSet('previewReminderPhoneLine', '+961 70 999 999');
});

it('shows one bilingual bubble and no language switch', function (): void {
    $this->actingAs(reminderPreviewTherapist());

    Livewire::test(PhysioSettingsRemindersTab::class)
        ->assertSee('Patients receive both languages in one message.')
        ->assertDontSeeHtml('aria-label="Preview language"')
        ->assertDontSeeHtml("x-show=\"lang === 'en'\"");
});

it('isolates every value of the Arabic half of the preview in bdi', function (): void {
    $this->actingAs(reminderPreviewTherapist());

    $html = Livewire::test(PhysioSettingsRemindersTab::class)->html();
    $arabicHalf = Illuminate\Support\Str::between($html, '<div dir="rtl" lang="ar">', 'شكراً لكم');

    foreach (['samplePatientName', 'sampleAppointmentDateAr', 'sampleAppointmentTimeAr', 'previewTherapistName()', 'previewLocationLine()'] as $value) {
        expect($arabicHalf)->toContain('<bdi x-text="'.$value.'"></bdi>');
    }

    // No letters in a phone: without dir="ltr" the bdi would take the RTL direction ("111 111 70 961+").
    expect($arabicHalf)->toContain('<bdi dir="ltr" x-text="previewPhone()"></bdi>');
});
