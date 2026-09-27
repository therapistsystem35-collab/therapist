<?php

declare(strict_types=1);

use App\Core\Support\FormFieldA11y;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

it('builds a stable error id from dotted wire keys', function (): void {
    expect(FormFieldA11y::errorId('createData.first_name'))->toBe('createData-first-name-error')
        ->and(FormFieldA11y::errorId('closeCaseForm_end_date'))->toBe('closeCaseForm-end-date-error');
});

it('emits aria-invalid false when the bag has no error for the key', function (): void {
    $bag = new ViewErrorBag;
    $bag->put('default', new MessageBag([]));

    expect(FormFieldA11y::inputAttributes('createData.phone', $bag))->toBe([
        'aria-invalid' => 'false',
    ]);
});

it('emits aria-invalid and aria-describedby when the bag has an error', function (): void {
    $messages = new MessageBag(['createData.phone' => ['Phone number is required.']]);
    $bag = new ViewErrorBag;
    $bag->put('default', $messages);

    expect(FormFieldA11y::inputAttributes('createData.phone', $bag))->toBe([
        'aria-invalid' => 'true',
        'aria-describedby' => 'createData-phone-error',
    ])->and(FormFieldA11y::toHtml('createData.phone', $bag))
        ->toContain('aria-invalid="true"')
        ->toContain('aria-describedby="createData-phone-error"');
});
