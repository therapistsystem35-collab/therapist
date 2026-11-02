<?php

declare(strict_types=1);

it('dispatches a DOM input event after syncing the computed E164 value', function (): void {
    $js = (string) file_get_contents(public_path('js/shared/flag-searchable-select.js'));

    expect($js)->toContain("return selected && digits ? '+' + selected.dial + digits : '';")
        ->and($js)->toContain('return 8;')
        ->and($js)->toContain('function padLebanonLocalDisplay')
        ->and($js)->toContain('hidden.value = value;')
        ->and($js)->toContain('hidden.dataset.lebanonPhoneE164 = value;')
        ->and($js)->toContain("hidden.dispatchEvent(new Event('input', { bubbles: true }));");
});
