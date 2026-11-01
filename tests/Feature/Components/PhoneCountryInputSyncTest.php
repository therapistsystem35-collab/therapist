<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminTherapistCreateModal;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

it('shows a leading 0 in the local field for a 7-digit lebanon number', function (): void {
    $html = Blade::render(
        '<x-phone-country-input id="ins-phone" model="profileForm_insurance_phone" value="1844622" />',
    );

    expect($html)->toContain('01844622')
        ->and($html)->not->toContain('local: "1844622"');
});

it('renders phone country inputs as named immediate Livewire fields', function (): void {
    $html = Blade::render(
        '<x-phone-country-input id="at-phone" model="createData.phone" value="" />',
    );

    expect($html)->toContain('id="at-phone"')
        ->and($html)->toContain('name="phone"')
        ->and($html)->toContain('wire:model.live="createData.phone"')
        ->and($html)->toContain('x-ref="hidden"')
        ->and($html)->toContain('data-wire-model="createData.phone"');
});

it('dispatches a DOM input event after syncing the computed E164 value', function (): void {
    $js = (string) file_get_contents(public_path('js/shared/flag-searchable-select.js'));

    expect($js)->toContain("return selected && digits ? '+' + selected.dial + digits : '';")
        ->and($js)->toContain('return 8;')
        ->and($js)->toContain('function padLebanonLocalDisplay')
        ->and($js)->toContain('hidden.value = value;')
        ->and($js)->toContain('hidden.dataset.lebanonPhoneE164 = value;')
        ->and($js)->toContain("hidden.dispatchEvent(new Event('input', { bubbles: true }));");
});


