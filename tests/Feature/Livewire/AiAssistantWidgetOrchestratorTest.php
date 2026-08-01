<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Livewire\AiAssistantWidget;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'ai-assistant.enabled' => true,
        'ai-assistant.require_addon' => false,
        'ai-assistant.min_route_confidence' => 0.5,
        'ai-assistant.gemini.api_key' => 'test-key',
        'ai-assistant.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        'ai-assistant.gemini.model' => 'gemini-3.6-flash',
        'ai-assistant.gemini.timeout' => 10,
        'ai-assistant.gemini.api_revision' => '2026-05-20',
    ]);
});

it('sends a message and shows database stub reply from orchestrator', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
            'id' => 'v1_test',
            'status' => 'completed',
            'steps' => [
                [
                    'type' => 'model_output',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => '{"capability":"database","confidence":0.97}',
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $this->actingAs($user);

    Livewire::test(AiAssistantWidget::class)
        ->set('draft', 'How many active patients do I have?')
        ->call('send')
        ->assertSet('draft', '')
        ->assertSee('Phase 2');
});

it('shows reject reply for out-of-scope routing', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
            'status' => 'completed',
            'steps' => [
                [
                    'type' => 'model_output',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => '{"capability":"reject","confidence":0.99}',
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $this->actingAs($user);

    Livewire::test(AiAssistantWidget::class)
        ->set('draft', 'Tell me a joke')
        ->call('send')
        ->assertSee(RejectCapability::REFUSAL_TEXT);
});

it('shows unavailable message when Gemini returns HTTP 500', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::response(['error' => 'boom'], 500),
    ]);

    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $this->actingAs($user);

    Livewire::test(AiAssistantWidget::class)
        ->set('draft', 'How many patients?')
        ->call('send')
        ->assertSee('Copilot is temporarily unavailable');
});
