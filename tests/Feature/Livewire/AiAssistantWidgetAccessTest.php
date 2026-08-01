<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Livewire\AiAssistantWidget;
use Livewire\Livewire;

it('shows ai chat widget after access changed event without page refresh', function (): void {
    config([
        'ai-assistant.enabled' => true,
        'ai-assistant.require_addon' => true,
    ]);

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
    );

    $this->actingAs($user);

    Livewire::test(AiAssistantWidget::class)
        ->assertSet('visible', false);

    TherapistAddon::query()->create([
        'therapist_id' => $user->id,
        'addon_catalog_id' => AddonCatalog::query()->where('addon_key', 'ai')->value('id'),
        'status' => AddonStatus::Active,
        'auto_renew' => true,
        'started_at' => now(),
        'current_period_ends_at' => now()->addMonth(),
        'activated_by' => $user->id,
    ]);

    Livewire::test(AiAssistantWidget::class)
        ->dispatch('ai-assistant-access-changed')
        ->assertSet('visible', true)
        ->assertSee('Toggle TheraLink Copilot');
});

it('shows ai chat widget without addon when require_addon is false', function (): void {
    config([
        'ai-assistant.enabled' => true,
        'ai-assistant.require_addon' => false,
    ]);

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $this->actingAs($user);

    Livewire::test(AiAssistantWidget::class)
        ->assertSet('visible', true)
        ->assertSee('Toggle TheraLink Copilot');
});
