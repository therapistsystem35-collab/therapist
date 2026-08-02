<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\Database\DatabaseCapability;
use App\Domains\AiAssistant\Capabilities\Database\DatabaseToolRegistry;
use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\GeminiToolTurnResult;
use App\Domains\AiAssistant\DTO\ToolCallData;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolProfile;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\LlmUsageAccumulator;
use App\Domains\AiAssistant\Support\ResolveToolDomain;
use App\Domains\AiAssistant\Support\ToolProfileManifest;

it('starts with basic profile tools and formats direct replies without continue', function (): void {
    config(['ai-assistant.tool_continue_with_tools' => false]);
    app(LlmUsageAccumulator::class)->reset();

    $startTools = null;

    $llm = Mockery::mock(IGeminiInteractionsClient::class);
    $llm->shouldReceive('routeToolDomain')->never();
    $llm->shouldReceive('startToolTurn')
        ->once()
        ->withArgs(function (string $system, string $user, array $tools) use (&$startTools): bool {
            $startTools = $tools;

            return str_contains($system, 'database-prompt-v6')
                && str_contains($system, 'Active domain: appointments')
                && str_contains($system, 'Profile: basic')
                && $tools !== [];
        })
        ->andReturn(new GeminiToolTurnResult(
            interactionId: 'test:1',
            status: 'requires_action',
            text: null,
            functionCalls: [
                new ToolCallData('call_1', 'appointmentCount', [
                    'start_date' => '2026-08-01',
                    'end_date' => '2026-08-31',
                ]),
            ],
        ));
    $llm->shouldReceive('continueWithToolResults')->never();

    $registry = new DatabaseToolRegistry([
        stubTool('searchPatients'),
        stubTool('getPatient'),
        stubTool('patientCount'),
        stubTool('getTodayAppointments'),
        stubTool('searchAppointments'),
        stubTool('getUpcomingAppointments'),
        stubTool('getMissedAppointments'),
        stubTool('appointmentCount', ['count' => 0, 'status' => 'all']),
        stubTool('getPracticeStats'),
    ]);

    $capability = new DatabaseCapability($llm, $registry, new ResolveToolDomain($llm));

    $reply = $capability->handle(
        new CopilotMessageData(
            therapistId: 1,
            message: 'How many appointments in August?',
            pageClass: '',
            patientMode: false,
        ),
        new CapabilityRouteResult(CopilotCapability::Database, 0.95),
    );

    $expected = count(array_filter(
        ToolProfileManifest::tools(ToolDomain::Appointments, ToolProfile::Basic),
        static fn (string $name): bool => $registry->has($name),
    ));

    expect($reply->text)->toBe('You have 0 appointments.')
        ->and($startTools)->not->toBeNull()
        ->and(count($startTools))->toBe($expected)
        ->and($expected)->toBeLessThanOrEqual(3)
        ->and(app(LlmUsageAccumulator::class)->responseStrategy()->value)->toBe('direct')
        ->and(app(LlmUsageAccumulator::class)->toolProfile())->toBe('basic');
});

it('continues without schemas when direct formatting is not possible', function (): void {
    config(['ai-assistant.tool_continue_with_tools' => false]);
    app(LlmUsageAccumulator::class)->reset();

    $continueTools = null;

    $llm = Mockery::mock(IGeminiInteractionsClient::class);
    $llm->shouldReceive('routeToolDomain')->never();
    $llm->shouldReceive('startToolTurn')
        ->once()
        ->andReturn(new GeminiToolTurnResult(
            interactionId: 'test:2',
            status: 'requires_action',
            text: null,
            functionCalls: [
                new ToolCallData('call_1', 'searchAppointments', [
                    'start_date' => '2026-08-01',
                    'end_date' => '2026-08-31',
                ]),
            ],
        ));
    $llm->shouldReceive('continueWithToolResults')
        ->once()
        ->withArgs(function (string $id, array $results, array $tools) use (&$continueTools): bool {
            $continueTools = $tools;

            return $id === 'test:2' && $tools === [];
        })
        ->andReturn(new GeminiToolTurnResult(
            interactionId: 'test:2',
            status: 'completed',
            text: 'Ali has one visit on Monday.',
            functionCalls: [],
        ));

    $registry = new DatabaseToolRegistry([
        stubTool('getTodayAppointments'),
        stubTool('searchAppointments', [
            'appointments' => [
                ['id' => 1, 'date' => '2026-08-03', 'start_time' => '09:00', 'status' => 'scheduled', 'patient_name' => 'Ali'],
            ],
        ]),
        stubTool('appointmentCount'),
    ]);

    $capability = new DatabaseCapability($llm, $registry, new ResolveToolDomain($llm));

    $reply = $capability->handle(
        new CopilotMessageData(
            therapistId: 1,
            message: 'Search appointments for Ali in August',
            pageClass: '',
            patientMode: false,
        ),
        new CapabilityRouteResult(CopilotCapability::Database, 0.95),
    );

    expect($reply->text)->toContain('Ali has one visit')
        ->and($continueTools)->toBe([])
        ->and(app(LlmUsageAccumulator::class)->responseStrategy()->value)->toBe('llm');
});

/**
 * @param  array<string, mixed>  $result
 */
function stubTool(string $name, array $result = ['ok' => true]): IAiTool
{
    return new class($name, $result) implements IAiTool
    {
        /**
         * @param  array<string, mixed>  $result
         */
        public function __construct(
            private readonly string $toolName,
            private readonly array $result,
        ) {}

        public function name(): string
        {
            return $this->toolName;
        }

        public function description(): string
        {
            return "Stub {$this->toolName}";
        }

        public function inputSchema(): array
        {
            return ['type' => 'object', 'properties' => new \stdClass];
        }

        public function execute(array $args, ToolExecutionContext $ctx): array
        {
            return $this->result;
        }
    };
}
