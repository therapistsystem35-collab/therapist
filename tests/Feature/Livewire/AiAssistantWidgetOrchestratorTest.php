<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\Reject\RefusalCopy;
use App\Domains\AiAssistant\Enums\RejectCode;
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
        'ai-assistant.rate_limit_per_minute' => 0,
        'ai-assistant.provider' => 'gemini',
        'ai-assistant.gemini.api_key' => 'test-key',
        'ai-assistant.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        'ai-assistant.gemini.model' => 'gemini-3.6-flash',
        'ai-assistant.gemini.timeout' => 10,
        'ai-assistant.gemini.api_revision' => '2026-05-20',
    ]);
});

it('sends a message and answers patientCount via database tools', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
            ->push([
                'id' => 'v1_route',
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
            ], 200)
            ->push([
                'id' => 'v1_tools',
                'status' => 'requires_action',
                'steps' => [
                    [
                        'type' => 'function_call',
                        'id' => 'call_1',
                        'name' => 'patientCount',
                        'arguments' => ['status' => 'active'],
                    ],
                ],
            ], 200)
            ->push([
                'id' => 'v1_final',
                'status' => 'completed',
                'output_text' => 'You have 0 active patients.',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => 'You have 0 active patients.',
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

    $component = Livewire::test(AiAssistantWidget::class)
        ->set('draft', 'How many active patients do I have?')
        ->call('send');

    $component
        ->assertSet('draft', '')
        ->assertReturned(fn (string $reply): bool => str_contains($reply, '0 active patients'));

    expect($component->get('messages'))->toHaveCount(2)
        ->and($component->get('messages')[0]['role'])->toBe('user')
        ->and($component->get('messages')[1]['role'])->toBe('assistant')
        ->and($component->get('messages')[1]['text'])->toContain('0 active patients');
});

it('answers appointmentCount via database tools', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
            ->push([
                'id' => 'v1_route',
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
            ], 200)
            ->push([
                'id' => 'v1_tools',
                'status' => 'requires_action',
                'steps' => [
                    [
                        'type' => 'function_call',
                        'id' => 'call_1',
                        'name' => 'appointmentCount',
                        'arguments' => [
                            'start_date' => '2026-08-01',
                            'end_date' => '2026-08-31',
                        ],
                    ],
                ],
            ], 200)
            ->push([
                'id' => 'v1_final',
                'status' => 'completed',
                'output_text' => 'You have 0 appointments in that range.',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => 'You have 0 appointments in that range.',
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
        ->set('draft', 'How many appointments in August?')
        ->call('send')
        ->assertReturned(fn (string $reply): bool => str_contains($reply, '0 appointments'));
});

it('answers attendanceRate via database tools', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
            ->push([
                'id' => 'v1_route',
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
            ], 200)
            ->push([
                'id' => 'v1_tools',
                'status' => 'requires_action',
                'steps' => [
                    [
                        'type' => 'function_call',
                        'id' => 'call_1',
                        'name' => 'attendanceRate',
                        'arguments' => [
                            'start_date' => '2026-08-01',
                            'end_date' => '2026-08-31',
                        ],
                    ],
                ],
            ], 200)
            ->push([
                'id' => 'v1_final',
                'status' => 'completed',
                'output_text' => 'Attendance rate is unavailable for that range (no completed or missed visits).',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => 'Attendance rate is unavailable for that range (no completed or missed visits).',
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
        ->set('draft', 'What is my attendance rate in August?')
        ->call('send')
        ->assertReturned(fn (string $reply): bool => str_contains($reply, 'Attendance rate'));
});

it('answers getTodayAppointments via database tools', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
            ->push([
                'id' => 'v1_route',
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
            ], 200)
            ->push([
                'id' => 'v1_tools',
                'status' => 'requires_action',
                'steps' => [
                    [
                        'type' => 'function_call',
                        'id' => 'call_1',
                        'name' => 'getTodayAppointments',
                        'arguments' => [],
                    ],
                ],
            ], 200)
            ->push([
                'id' => 'v1_final',
                'status' => 'completed',
                'output_text' => 'You have no appointments today.',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => 'You have no appointments today.',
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
        ->set('draft', 'Who do I see today?')
        ->call('send')
        ->assertReturned(fn (string $reply): bool => str_contains($reply, 'no appointments today'));
});

it('injects page context patient_id into getDiagnosis when the model omits it', function (): void {
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $patient = \App\Domains\Patients\Models\Patient::factory()->create([
        'therapist_id' => $user->id,
        'file_no' => 'P-0001',
    ]);
    $patient->user->update([
        'first_name' => 'Ahmed',
        'middle_name' => null,
        'last_name' => 'Hassan',
    ]);

    \App\Domains\Injuries\Models\Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $user->id,
        'title' => 'Left knee ACL',
        'diagnose' => 'ACL tear grade II',
        'status' => 'active',
    ]);

    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::sequence()
            ->push([
                'id' => 'v1_route',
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
            ], 200)
            ->push([
                'id' => 'v1_tools',
                'status' => 'requires_action',
                'steps' => [
                    [
                        'type' => 'function_call',
                        'id' => 'call_1',
                        'name' => 'getDiagnosis',
                        'arguments' => [],
                    ],
                ],
            ], 200)
            ->push([
                'id' => 'v1_final',
                'status' => 'completed',
                'output_text' => 'Diagnosis on file: ACL tear grade II.',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => 'Diagnosis on file: ACL tear grade II.',
                            ],
                        ],
                    ],
                ],
            ], 200),
    ]);

    $this->actingAs($user);

    Livewire::test(AiAssistantWidget::class)
        ->call('setPageContext', ['patient_id' => (int) $patient->id])
        ->set('draft', "What's the diagnosis?")
        ->call('send')
        ->assertReturned(fn (string $reply): bool => str_contains($reply, 'ACL tear grade II'));
});

it('refuses delete requests without calling mutating tools', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
            'id' => 'v1_route',
            'status' => 'completed',
            'steps' => [
                [
                    'type' => 'model_output',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => '{"capability":"database","confidence":0.95,"reject_code":null}',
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
        ->set('draft', 'Delete patient X')
        ->call('send')
        ->assertReturned(RefusalCopy::for(RejectCode::Mutation));

    Http::assertSentCount(1);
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
        ->call('send', 'Tell me a joke')
        ->assertReturned(RefusalCopy::for(RejectCode::OtherOfftopic))
        ->assertSet('messages.1.text', RefusalCopy::for(RejectCode::OtherOfftopic));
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
        ->call('send', 'How many patients?')
        ->assertReturned('Copilot is temporarily unavailable. Please try again in a moment.')
        ->assertSet('messages.1.text', 'Copilot is temporarily unavailable. Please try again in a moment.');
});

it('rate-limits Copilot send after the configured per-minute quota', function (): void {
    config(['ai-assistant.rate_limit_per_minute' => 2]);

    Http::fake([
        'generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
            'status' => 'completed',
            'steps' => [
                [
                    'type' => 'model_output',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => '{"capability":"reject","confidence":0.99,"reject_code":"other_offtopic"}',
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

    \App\Domains\AiAssistant\Support\AiAssistantRateLimiter::clear((int) $user->id);

    $this->actingAs($user);

    $component = Livewire::test(AiAssistantWidget::class);

    $component->call('send', 'Tell me a joke')
        ->assertReturned(RefusalCopy::for(RejectCode::OtherOfftopic));
    $component->call('send', 'Another joke please')
        ->assertReturned(RefusalCopy::for(RejectCode::OtherOfftopic));

    $component->call('send', 'Yet another')
        ->assertReturned('You’re sending messages too quickly. Please wait a moment and try again.');
});
