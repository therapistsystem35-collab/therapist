<?php

declare(strict_types=1);

use App\Domains\Contact\Models\ContactSubmission;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ContactSubmissions;
use Livewire\Livewire;

it('renders contact submissions in the table and full captured data in the details modal', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $submission = ContactSubmission::query()->create([
        'name' => 'Maya Contact',
        'email' => 'maya.contact@example.com',
        'phone' => '+961 70 555 444',
        'enquiry_type' => 'product_question',
        'subject' => 'Question about patient reporting',
        'message' => 'This is the complete private contact message that remains visible to an authorized administrator.',
        'ip_address' => '198.51.100.77',
        'user_agent' => 'TheraLink Admin Test Browser',
        'submitted_at' => '2026-07-22 09:30:00',
    ]);

    Livewire::test(ContactSubmissions::class)
        ->assertSuccessful()
        ->assertSee('Contact Submissions')
        ->assertSee('Maya Contact')
        ->assertSee('Product question')
        ->assertSee('Question about patient reporting')
        ->assertDontSee('maya.contact@example.com')
        ->assertDontSee('This is the complete private contact message that remains visible to an authorized administrator.')
        ->call('viewDetails', $submission->id)
        ->assertSee('maya.contact@example.com')
        ->assertSee('+961 70 555 444')
        ->assertSee('This is the complete private contact message that remains visible to an authorized administrator.')
        ->assertSee('198.51.100.77')
        ->assertSee('TheraLink Admin Test Browser')
        ->assertSee('2026-07-22 09:30');
});

it('filters contact submissions server-side by name or email', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    ContactSubmission::query()->create([
        'name' => 'Visible Person',
        'email' => 'visible.person@example.com',
        'enquiry_type' => 'feedback',
        'subject' => 'Visible subject',
        'message' => 'This submission should remain visible after applying the search filter.',
        'submitted_at' => now(),
    ]);

    ContactSubmission::query()->create([
        'name' => 'Hidden Person',
        'email' => 'hidden.person@example.com',
        'enquiry_type' => 'other',
        'subject' => 'Hidden subject',
        'message' => 'This submission should be removed from the filtered result set.',
        'submitted_at' => now()->subMinute(),
    ]);

    Livewire::test(ContactSubmissions::class)
        ->set('search', 'VISIBLE.PERSON@EXAMPLE.COM')
        ->assertSee('Visible Person')
        ->assertDontSee('Hidden Person')
        ->set('search', 'Hidden Person')
        ->assertSee('Hidden Person')
        ->assertDontSee('Visible Person');
});
