<?php

declare(strict_types=1);

use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ContactSubmissions;
use App\Livewire\ContactSubmissionBadge;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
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

    expect($submission->fresh()->getAttribute('viewed_at'))->not->toBeNull();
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

it('marks a submission viewed and refreshes the sidebar badge when details are opened', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $submission = ContactSubmission::query()->create([
        'name' => 'Unread Contact',
        'email' => 'unread.contact@example.com',
        'enquiry_type' => 'feedback',
        'subject' => 'Unread subject',
        'message' => 'Unread message',
        'submitted_at' => now(),
    ]);

    Livewire::test(ContactSubmissions::class)
        ->call('viewDetails', $submission->id)
        ->assertDispatched('refresh-sidebar')
        ->assertSet('showDetailsModal', true);

    expect($submission->fresh()->getAttribute('viewed_at'))->not->toBeNull();
});

it('renders and refreshes the contact submissions sidebar badge count', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    ContactSubmission::query()->update(['viewed_at' => now()]);

    $first = ContactSubmission::query()->create([
        'name' => 'First Unviewed',
        'email' => 'first.unviewed@example.com',
        'enquiry_type' => 'feedback',
        'subject' => 'First subject',
        'message' => 'First message',
        'submitted_at' => now(),
    ]);
    ContactSubmission::query()->create([
        'name' => 'Second Unviewed',
        'email' => 'second.unviewed@example.com',
        'enquiry_type' => 'other',
        'subject' => 'Second subject',
        'message' => 'Second message',
        'submitted_at' => now(),
    ]);
    $viewed = ContactSubmission::query()->create([
        'name' => 'Already Viewed',
        'email' => 'already.viewed@example.com',
        'enquiry_type' => 'product_question',
        'subject' => 'Viewed subject',
        'message' => 'Viewed message',
        'submitted_at' => now(),
    ]);
    $viewed->forceFill(['viewed_at' => now()])->save();

    $component = Livewire::test(ContactSubmissionBadge::class)
        ->assertSet('count', 2)
        ->assertSeeHtml('wire:poll.visible.45s="refresh"')
        ->assertSeeHtml('data-sidebar="menu-badge"')
        ->assertSee('2');

    app(\App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService::class)
        ->markAsViewed($first);

    $component
        ->dispatch('refresh-sidebar')
        ->assertSet('count', 1)
        ->assertSee('1');
});

it('attaches the contact submissions badge to the contact submissions nav item only', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    ContactSubmission::query()->update(['viewed_at' => now()]);

    ContactSubmission::query()->create([
        'name' => 'Sidebar Unviewed',
        'email' => 'sidebar.unviewed@example.com',
        'enquiry_type' => 'feedback',
        'subject' => 'Sidebar subject',
        'message' => 'Sidebar message',
        'submitted_at' => now(),
    ]);

    $html = view('filament.shared.laralcn.sidebar-nav-groups', [
        'panelId' => 'admin',
        'navGroups' => [
            NavigationGroup::make('System')->items([
                NavigationItem::make('Contact Submissions')->url('/admin/contact-submissions'),
                NavigationItem::make('Settings')->url('/admin/settings'),
            ]),
        ],
    ])->render();

    $contactSubmissionsPosition = strpos($html, 'href="/admin/contact-submissions"');
    $badgePosition = strpos($html, 'data-sidebar="menu-badge"');
    $settingsPosition = strpos($html, 'href="/admin/settings"');

    expect($contactSubmissionsPosition)->not->toBeFalse()
        ->and($badgePosition)->not->toBeFalse()
        ->and($settingsPosition)->not->toBeFalse()
        ->and($badgePosition)->toBeGreaterThan($contactSubmissionsPosition)
        ->and($badgePosition)->toBeLessThan($settingsPosition)
        ->and(substr_count($html, 'data-sidebar="menu-badge"'))->toBe(1);
});
