<?php

declare(strict_types=1);

use App\Core\Logging\LogBullRedactionProcessor;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\FilterHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;

it('redacts LogBull record messages, nested context, and exception objects', function (): void {
    $processor = new LogBullRedactionProcessor();
    $exception = new RuntimeException('Failed for patient@example.test at +96171111222');

    $record = new LogRecord(
        datetime: new DateTimeImmutable('2026-07-29 12:00:00'),
        channel: 'logbull',
        level: Level::Error,
        message: 'Sending report to raw.person@example.test',
        context: [
            'email' => 'raw.person@example.test',
            'nested' => [
                'phone' => '+96171111222',
            ],
            'exception' => $exception,
        ],
    );

    $redacted = $processor($record);
    $payload = json_encode([
        'message' => $redacted->message,
        'context' => $redacted->context,
    ]);

    expect($redacted->message)->toBe('Sending report to r***@example.test')
        ->and($payload)->not->toContain('raw.person@example.test')
        ->and($payload)->not->toContain('patient@example.test')
        ->and($payload)->not->toContain('+96171111222')
        ->and($redacted->context['nested']['phone'])->toBe('***22')
        ->and($redacted->context['exception']['message'])->toBe('Failed for p***@example.test at ***22');
});

it('applies redaction and level filtering to the runtime LogBull channel', function (): void {
    Log::forgetChannel('logbull');

    $logger = Log::channel('logbull')->getLogger();

    $processorClasses = array_map(
        static fn (object $processor): string => $processor::class,
        $logger->getProcessors(),
    );

    expect($logger)->toBeInstanceOf(Logger::class)
        ->and($processorClasses)->toContain(LogBullRedactionProcessor::class)
        ->and($logger->getHandlers())->each->toBeInstanceOf(FilterHandler::class);
});

it('still taps redaction when LogBull is unconfigured', function (): void {
    config(['logging.channels.logbull.project_id' => '']);
    Log::forgetChannel('logbull');

    $logger = Log::channel('logbull')->getLogger();

    $processorClasses = array_map(
        static fn (object $processor): string => $processor::class,
        $logger->getProcessors(),
    );

    expect($logger)->toBeInstanceOf(Logger::class)
        ->and($processorClasses)->toContain(LogBullRedactionProcessor::class)
        ->and($logger->getHandlers())->each->toBeInstanceOf(FilterHandler::class);

    Log::forgetChannel('logbull');
});

it('applies redaction to the runtime single log channel', function (): void {
    Log::forgetChannel('single');

    $logger = Log::channel('single')->getLogger();

    $processorClasses = array_map(
        static fn (object $processor): string => $processor::class,
        $logger->getProcessors(),
    );

    expect($logger)->toBeInstanceOf(Logger::class)
        ->and($processorClasses)->toContain(LogBullRedactionProcessor::class);
});
