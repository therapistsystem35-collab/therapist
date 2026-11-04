<?php

declare(strict_types=1);

use App\Domains\Automation\Support\WhatsAppErrorExplanation;

it('explains every catalogued Meta code in plain words', function (string $code, string $reason, string $label): void {
    $explanation = WhatsAppErrorExplanation::for($code);

    expect($explanation->reason)->toBe($reason)
        ->and($explanation->label)->toBe($label)
        ->and($explanation->explanation)->not->toBe('')
        ->and($explanation->whatToDo)->not->toBe('')
        ->and(WhatsAppErrorExplanation::codesFor($reason))->toContain($code);
})->with([
    ['131026', 'not_on_whatsapp', 'Number cannot receive WhatsApp'],
    ['131049', 'meta_limited', 'Held back by WhatsApp'],
    ['131050', 'patient_stopped', 'Patient stopped these messages'],
    ['131047', 'window_closed', 'Message window closed'],
    ['131051', 'unsupported_message', 'Message type not supported'],
    ['131052', 'media_failed', 'Media could not be downloaded'],
    ['131053', 'media_failed', 'Media could not be uploaded'],
    ['131056', 'too_many_to_number', 'Too many messages to this number'],
    ['131048', 'spam_limit', 'Sending limited for spam'],
    ['130429', 'rate_limit', 'Sending too fast'],
    ['80007', 'rate_limit', 'Account rate limit reached'],
    ['131000', 'meta_error', 'WhatsApp had a problem'],
    ['131005', 'permission', 'Permission missing'],
    ['131008', 'template_values', 'A message value was missing'],
    ['131009', 'template_values', 'A message value was not accepted'],
    ['131016', 'meta_error', 'WhatsApp is overloaded'],
    ['131021', 'same_number', 'Sent to our own number'],
    ['131030', 'not_allowed_test', 'Number not on the test list'],
    ['131031', 'account_locked', 'WhatsApp account locked'],
    ['131042', 'payment', 'Payment problem'],
    ['131045', 'number_not_registered', 'Sending number not registered'],
    ['131057', 'account_maintenance', 'Account in maintenance'],
    ['132000', 'template_values', 'Wrong number of values'],
    ['132001', 'template_missing', 'Template not found'],
    ['132005', 'template_values', 'Message too long'],
    ['132007', 'template_policy', 'Template breaks a policy'],
    ['132012', 'template_values', 'A value has the wrong format'],
    ['132015', 'template_paused', 'Template paused'],
    ['132016', 'template_disabled', 'Template disabled'],
    ['133010', 'number_not_registered', 'Sending number not registered'],
    ['135000', 'meta_error', 'Unknown WhatsApp error'],
    ['190', 'access_token', 'Access token expired'],
    ['368', 'policy_block', 'Blocked for a policy issue'],
    ['100', 'bad_request', 'Request not accepted'],
]);

it('gives an unknown code a generic explanation that still names the code', function (): void {
    $explanation = WhatsAppErrorExplanation::for('999123');

    expect($explanation->reason)->toBe('other_999123')
        ->and($explanation->label)->toBe('WhatsApp error 999123')
        ->and(WhatsAppErrorExplanation::codesFor('other_999123'))->toBe([]);
});

it('explains a refusal that never reached Meta', function (?string $code): void {
    expect(WhatsAppErrorExplanation::for($code)->reason)->toBe('not_sent_by_app')
        ->and(WhatsAppErrorExplanation::for($code)->label)->toBe('Could not be sent');
})->with([null, '', '  ']);
