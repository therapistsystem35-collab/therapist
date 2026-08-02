<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\CopilotChatText;

it('strips markdown and keeps readable line breaks', function (): void {
    $raw = <<<'TXT'
Here's the patient info for file **P-0001**:

- **Name:** Ali عباس Sweid
- **Phone:** +96103350740
- **Email:** asweid657@gmail.com
- **Date of Birth:** 2026-07-13
- **Status:** Active

Would you like more details?
TXT;

    $out = CopilotChatText::normalize($raw);

    expect($out)->not->toContain('**')
        ->and($out)->toContain('• Name: Ali عباس Sweid')
        ->and($out)->toContain('• Phone: +96103350740')
        ->and($out)->toContain('13 Jul 2026')
        ->and($out)->not->toContain('2026-07-13')
        ->and($out)->toContain("\n")
        ->and($out)->toContain('Would you like more details?');
});

it('splits single-line field dumps into readable bullets', function (): void {
    $raw = "Here's the patient info for file **P-0001**: - **Name:** Ali عباس Sweid - **Phone:** +96103350740 - **Email:** asweid657@gmail.com - **Date of Birth:** 2026-07-13 - **Status:** Active Would you like more details, such as their case summary?";

    $out = CopilotChatText::normalize($raw);

    expect($out)->not->toContain('**')
        ->and($out)->toContain("• Name: Ali عباس Sweid\n")
        ->and($out)->toContain("• Phone: +96103350740\n")
        ->and($out)->toContain('• Date of Birth: 13 Jul 2026')
        ->and($out)->toContain("• Status: Active\n\nWould you like more details");
});

it('returns empty for blank input', function (): void {
    expect(CopilotChatText::normalize("  \n  "))->toBe('');
});

it('soft-trims long replies to max_reply_chars', function (): void {
    config(['ai-assistant.max_reply_chars' => 80]);

    $raw = str_repeat('Patient details line. ', 20);
    $out = CopilotChatText::normalize($raw);

    expect(mb_strlen($out))->toBeLessThanOrEqual(81)
        ->and($out)->toEndWith('…');
});
