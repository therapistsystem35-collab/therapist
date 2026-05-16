<?php

declare(strict_types=1);

use App\Domains\Templates\Actions\DeleteCustomTemplateAction;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;

it('removes a custom template from the database', function () {
    $therapist = makeTherapistProfile();
    $template = Template::query()->create([
        'therapist_id' => $therapist->user_id,
        'name' => 'Delete me',
        'desc' => null,
        'type' => 'custom',
        'level' => 'case',
        'is_default' => false,
    ]);

    app(DeleteCustomTemplateAction::class)->execute($template);

    expect(DB::table('templates')->where('id', $template->id)->exists())->toBeFalse();
});

it('throws when attempting to delete a system template', function () {
    $template = Template::query()->create([
        'therapist_id' => null,
        'name' => 'System ROM',
        'desc' => null,
        'type' => 'system',
        'level' => 'case',
        'is_default' => true,
    ]);

    expect(fn () => app(DeleteCustomTemplateAction::class)->execute($template))
        ->toThrow(Exception::class, 'Cannot delete system templates.');
});

it('does not delete the template row when deletion is rejected', function () {
    $template = Template::query()->create([
        'therapist_id' => null,
        'name' => 'Locked system',
        'desc' => null,
        'type' => 'system',
        'level' => 'patient',
        'is_default' => true,
    ]);

    try {
        app(DeleteCustomTemplateAction::class)->execute($template);
    } catch (Exception) {
        // expected
    }

    expect(DB::table('templates')->where('id', $template->id)->exists())->toBeTrue();
});
