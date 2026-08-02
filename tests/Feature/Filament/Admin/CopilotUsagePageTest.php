<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Models\AiAssistantTurnLog;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\CopilotUsage;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('lists turn logs and shows full details in the modal', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $sessionId = (string) Str::uuid();

    $log = AiAssistantTurnLog::query()->create([
        'chat_session_id' => $sessionId,
        'therapist_id' => 77,
        'prompt' => 'Find patient P-0001 for me please',
        'response' => 'Name: Ali Abbas Sweid\nFile No: P-0001',
        'prompt_tokens' => 120,
        'response_tokens' => 45,
        'total_tokens' => 165,
        'duration_ms' => 980,
        'tool_domain' => 'patients',
        'tools_loaded' => 8,
        'llm_calls' => 2,
        'tool_profile' => 'basic',
        'tool_schema_tokens' => 280,
        'tool_result_tokens' => 120,
        'response_strategy' => 'direct',
        'created_at' => now(),
    ]);

    Livewire::test(CopilotUsage::class)
        ->assertSuccessful()
        ->assertSee('Copilot Usage')
        ->assertSee('Total turns')
        ->assertSee('Total tokens')
        ->assertSee('Unique sessions')
        ->assertSee('Avg duration')
        ->assertSee('Usage analytics')
        ->assertSee('Turns over time')
        ->assertSee('Tokens over time')
        ->assertSee('Top therapists by turns')
        ->assertSee('77')
        ->assertSee('Find patient P-0001')
        ->assertSee('patients')
        ->assertSee('basic')
        ->assertSee('8 tools')
        ->assertSee('direct')
        ->assertSee('120')
        ->assertSee('45')
        ->assertSee('165')
        ->assertDontSee('Name: Ali Abbas Sweid')
        ->call('viewDetails', $log->id)
        ->assertSet('showDetailsModal', true)
        ->assertSee($sessionId)
        ->assertSee('Find patient P-0001 for me please')
        ->assertSee('Name: Ali Abbas Sweid')
        ->assertSee('File No: P-0001')
        ->assertSee('980')
        ->assertSee('patients')
        ->assertSee('Schema tokens');
});

it('filters turn logs by therapist id on the admin page', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    AiAssistantTurnLog::query()->create([
        'chat_session_id' => (string) Str::uuid(),
        'therapist_id' => 11,
        'prompt' => 'Visible therapist turn',
        'response' => 'ok',
        'prompt_tokens' => 1,
        'response_tokens' => 1,
        'total_tokens' => 2,
        'duration_ms' => 10,
        'created_at' => now(),
    ]);

    AiAssistantTurnLog::query()->create([
        'chat_session_id' => (string) Str::uuid(),
        'therapist_id' => 22,
        'prompt' => 'Hidden therapist turn',
        'response' => 'ok',
        'prompt_tokens' => 1,
        'response_tokens' => 1,
        'total_tokens' => 2,
        'duration_ms' => 10,
        'created_at' => now()->subSecond(),
    ]);

    Livewire::test(CopilotUsage::class)
        ->set('search', '11')
        ->assertSee('Visible therapist turn')
        ->assertDontSee('Hidden therapist turn')
        ->set('search', '22')
        ->assertSee('Hidden therapist turn')
        ->assertDontSee('Visible therapist turn');
});

it('changes the per-page limit', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    foreach (range(1, 12) as $i) {
        AiAssistantTurnLog::query()->create([
            'chat_session_id' => (string) Str::uuid(),
            'therapist_id' => 1,
            'prompt' => sprintf('Unique turn prompt %02d', $i),
            'response' => "Reply {$i}",
            'prompt_tokens' => $i,
            'response_tokens' => $i,
            'total_tokens' => $i * 2,
            'duration_ms' => 100,
            'created_at' => now()->subSeconds($i),
        ]);
    }

    Livewire::test(CopilotUsage::class)
        ->assertSee('Unique turn prompt 12')
        ->assertDontSee('Unique turn prompt 01')
        ->set('perPage', 25)
        ->assertSee('Unique turn prompt 12')
        ->assertSee('Unique turn prompt 01');
});
