<?php

declare(strict_types=1);

use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Users\Models\User;
use Database\Seeders\DemoLibrarySeeder;
use Database\Seeders\DemoTherapistAccountSeeder;

it('configures and repairs the demo pain question as a bounded scale', function (): void {
    $therapist = User::factory()->create([
        'email' => DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL,
    ]);

    $this->seed(DemoLibrarySeeder::class);

    $template = Template::query()
        ->where('user_id', $therapist->id)
        ->where('name', 'Lower Back Follow-Up')
        ->sole();
    $painField = TemplateField::query()
        ->where('template_id', $template->id)
        ->where('field_key', 'pain_today')
        ->sole();

    expect($painField->type)->toBe('scale')
        ->and($painField->option_json)->toBe(['min' => 0, 'max' => 10, 'step' => 1]);

    $painField->update(['type' => 'number', 'option_json' => null]);

    $this->seed(DemoLibrarySeeder::class);

    expect($painField->refresh()->type)->toBe('scale')
        ->and($painField->option_json)->toBe(['min' => 0, 'max' => 10, 'step' => 1])
        ->and(Template::query()
            ->where('user_id', $therapist->id)
            ->where('name', 'Lower Back Follow-Up')
            ->count())->toBe(1);
});
