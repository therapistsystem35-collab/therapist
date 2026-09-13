<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistCreateModal;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

describe('AdminTherapistCreateModal standalone component', function () {

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function adminTherapistModalCreatePayload(int $planId, array $overrides = []): array
    {
        return array_merge([
            'email' => '',
            'first_name' => 'Modal',
            'middle_name' => '',
            'last_name' => 'Create',
            'phone' => '+96170'.substr((string) random_int(1000000, 9999999), 0, 6),
            'date_of_birth' => '',
            'type' => '',
            'license_nb' => '',
            'clinic_address' => '',
            'plan_id' => (string) $planId,
            'duration_months' => '1',
            'custom_discount_percent' => '',
            'include_discount' => '0',
            'discount_id' => '',
            'password' => '',
            'password_confirmation' => '',
        ], $overrides);
    }

    it('mounts for authenticated admin', function (): void {
        $admin = User::factory()->admin()->create([
            'email' => 'admin-therapist-modal-'.uniqid().'@theralink.test',
        ]);
        actingAs($admin);

        Livewire::test(AdminTherapistCreateModal::class)
            ->assertOk()
            ->assertSet('createData.email', '');
    });

    it('handles open-admin-add-therapist by resetting create form', function (): void {
        $admin = User::factory()->admin()->create([
            'email' => 'admin-therapist-open-'.uniqid().'@theralink.test',
        ]);
        actingAs($admin);

        Livewire::test(AdminTherapistCreateModal::class)
            ->set('createData.email', 'stale@example.com')
            ->set('createData.first_name', 'Stale')
            ->dispatch('open-admin-add-therapist')
            ->assertSet('createData.email', '')
            ->assertSet('createData.first_name', '');
    });

    it('creates a therapist and dispatches directory refresh', function (): void {
        $admin = User::factory()->admin()->create([
            'email' => 'admin-therapist-create-'.uniqid().'@theralink.test',
        ]);
        $plan = SubscriptionPlan::factory()->create([
            'is_active' => true,
            'has_1_month' => true,
            'price' => 50,
        ]);
        actingAs($admin);

        $phone = '+96170'.substr((string) random_int(1000000, 9999999), 0, 6);

        Livewire::test(AdminTherapistCreateModal::class)
            ->call('submitNewTherapist', adminTherapistModalCreatePayload((int) $plan->id, [
                'phone' => $phone,
            ]))
            ->assertHasNoErrors()
            ->assertDispatched('close-create-therapist-modal')
            ->assertDispatched('admin-therapist-directory-changed');

        expect(
            TherapistProfile::query()
                ->whereHas('user', fn ($q) => $q->where('phone', $phone))
                ->exists()
        )->toBeTrue();
    });
});
