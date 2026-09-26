<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Exports\Support\AdminExportLimits;
use App\Domains\PublicIntake\Submissions\Actions\ExportContactSubmissionsAction;
use App\Domains\PublicIntake\Submissions\DTO\ContactSubmissionExportData;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\ContactSubmissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/** @param array<string, mixed> $overrides */
function createContactSubmissionForEnhancements(array $overrides = []): ContactSubmission
{
    return ContactSubmission::query()->create(array_merge([
        'name' => 'Contact Person',
        'email' => 'contact.person@example.com',
        'phone' => '+961 70 123 456',
        'enquiry_type' => 'product_question',
        'subject' => 'Contact submission subject',
        'message' => 'A complete contact submission message with enough detail for the administrator.',
        'ip_address' => '198.51.100.42',
        'user_agent' => 'TheraLink Contact Enhancement Test Browser',
        'submitted_at' => '2026-07-20 10:30:00',
    ], $overrides));
}

/** @return list<list<string>> */
function parseContactSubmissionsCsv(string $contents): array
{
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $contents);
    rewind($handle);

    $rows = [];
    while (($row = fgetcsv($handle)) !== false) {
        $rows[] = $row;
    }

    fclose($handle);

    return $rows;
}

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('opens a read-only details modal with the full submission data', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $fullMessage = trim(str_repeat('Full private contact message. ', 12));
    $fullUserAgent = trim(str_repeat('Long Browser Agent ', 8));
    $submission = createContactSubmissionForEnhancements([
        'name' => 'Modal Contact',
        'email' => 'modal.contact@example.com',
        'phone' => '+961 70 999 888',
        'subject' => 'Modal details subject',
        'message' => $fullMessage,
        'user_agent' => $fullUserAgent,
    ]);

    Livewire::test(ContactSubmissions::class)
        ->assertSee('View Details')
        ->assertSee('Modal Contact')
        ->assertDontSee($fullMessage)
        ->assertDontSee('modal.contact@example.com')
        ->call('viewDetails', $submission->id)
        ->assertSet('showDetailsModal', true)
        ->assertSee('Modal Contact')
        ->assertSee('modal.contact@example.com')
        ->assertSee('+961 70 999 888')
        ->assertSee('Modal details subject')
        ->assertSee($fullMessage)
        ->assertSee($fullUserAgent);
});

it('deletes a contact submission from the details modal', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $submission = createContactSubmissionForEnhancements([
        'name' => 'Delete Me',
        'email' => 'delete.me@example.com',
    ]);

    Livewire::test(ContactSubmissions::class)
        ->call('viewDetails', $submission->id)
        ->call('deleteSubmission')
        ->assertSet('showDetailsModal', false)
        ->assertDontSee('Delete Me');

    expect(ContactSubmission::query()->whereKey($submission->id)->exists())->toBeFalse();
});

it('exports the expected unfiltered CSV columns and rows with formula guarding and an audit event', function (): void {
    $admin = User::factory()->admin()->create();
    createContactSubmissionForEnhancements([
        'name' => '=Formula Contact',
        'email' => 'formula@example.com',
        'subject' => 'Expected export subject',
    ]);
    createContactSubmissionForEnhancements([
        'name' => 'Second Contact',
        'email' => 'second@example.com',
        'submitted_at' => '2026-07-19 09:00:00',
    ]);

    $service = app(ContactSubmissionAdminService::class);
    $binary = app(ExportContactSubmissionsAction::class)->generate(
        new ContactSubmissionExportData($admin->id, $service->buildFilter()),
        AdminExportLimits::MAX_ROWS,
    );
    $rows = parseContactSubmissionsCsv($binary->contents);

    expect($rows[0])->toBe([
        'Name', 'Email', 'Phone', 'Enquiry Type', 'Subject', 'Message', 'IP Address', 'User Agent', 'Submitted At',
    ])->and($rows)->toHaveCount(3)
        ->and($rows[1][0])->toBe("'=Formula Contact")
        ->and($rows[1][4])->toBe('Expected export subject');

    $audit = AuditLog::query()->where('action', 'admin.contact_submissions_exported')->sole();
    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->new_values['result_count'])->toBe(2)
        ->and(json_encode($audit->new_values))->not->toContain('formula@example.com')
        ->not->toContain('Expected export subject');
});

it('exports only submissions inside the active custom date range', function (): void {
    CarbonImmutable::setTestNow('2026-07-22 12:00:00');
    $admin = User::factory()->admin()->create();
    createContactSubmissionForEnhancements(['name' => 'Inside Date Export', 'submitted_at' => '2026-07-15 12:00:00']);
    createContactSubmissionForEnhancements(['name' => 'Outside Date Export', 'submitted_at' => '2026-06-15 12:00:00']);

    $service = app(ContactSubmissionAdminService::class);
    $filter = $service->buildFilter(datePreset: 'custom', dateFrom: '2026-07-10', dateTo: '2026-07-20');
    $binary = app(ExportContactSubmissionsAction::class)->generate(
        new ContactSubmissionExportData($admin->id, $filter),
        AdminExportLimits::MAX_ROWS,
    );

    expect($binary->contents)->toContain('Inside Date Export')
        ->not->toContain('Outside Date Export');
});

it('exports only submissions in the active enquiry category', function (): void {
    $admin = User::factory()->admin()->create();
    createContactSubmissionForEnhancements(['name' => 'Feedback Export', 'enquiry_type' => 'feedback']);
    createContactSubmissionForEnhancements(['name' => 'Other Export', 'enquiry_type' => 'other']);

    $service = app(ContactSubmissionAdminService::class);
    $filter = $service->buildFilter(enquiryType: 'feedback');
    $binary = app(ExportContactSubmissionsAction::class)->generate(
        new ContactSubmissionExportData($admin->id, $filter),
        AdminExportLimits::MAX_ROWS,
    );
    expect($binary->contents)->toContain('Feedback Export')
        ->not->toContain('Other Export');
});

it('queues the authenticated CSV endpoint with its requested filters', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    createContactSubmissionForEnhancements(['name' => 'Endpoint Feedback', 'enquiry_type' => 'feedback']);
    createContactSubmissionForEnhancements(['name' => 'Endpoint Other', 'enquiry_type' => 'other']);

    $response = $this->actingAs($admin)
        ->from('/admin-dashboard/contact-submissions')
        ->post('/admin-dashboard/exports/contact-submissions', ['enquiry_type' => 'feedback']);

    $response->assertRedirect('/admin-dashboard/contact-submissions');
    Queue::assertPushed(\App\Domains\Exports\Jobs\GenerateAdminExportJob::class);

    $request = \App\Domains\Exports\Models\AdminExportRequest::query()->sole();
    expect($request->export_type)->toBe(\App\Domains\Exports\Enums\AdminExportType::ContactSubmissionsCsv)
        ->and($request->payload['enquiry_type'] ?? null)->toBe('feedback');
});

it('narrows the displayed table by a custom date range', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    createContactSubmissionForEnhancements(['name' => 'Inside Date Table', 'submitted_at' => '2026-07-15 12:00:00']);
    createContactSubmissionForEnhancements(['name' => 'Outside Date Table', 'submitted_at' => '2026-06-15 12:00:00']);

    Livewire::test(ContactSubmissions::class)
        ->set('dateFrom', '2026-07-10')
        ->set('dateTo', '2026-07-20')
        ->call('applyFilters')
        ->assertSee('Inside Date Table')
        ->assertDontSee('Outside Date Table');
});

it('narrows the displayed table by enquiry category', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    createContactSubmissionForEnhancements(['name' => 'Feedback Table', 'enquiry_type' => 'feedback']);
    createContactSubmissionForEnhancements(['name' => 'Other Table', 'enquiry_type' => 'other']);

    Livewire::test(ContactSubmissions::class)
        ->set('enquiryType', 'feedback')
        ->assertSee('Feedback Table')
        ->assertDontSee('Other Table');
});

it('combines search date and category filters with AND logic', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    createContactSubmissionForEnhancements([
        'name' => 'Target Combined',
        'email' => 'target@example.com',
        'enquiry_type' => 'feedback',
        'submitted_at' => '2026-07-15 12:00:00',
    ]);
    createContactSubmissionForEnhancements([
        'name' => 'Target Wrong Category',
        'email' => 'target-wrong-category@example.com',
        'enquiry_type' => 'other',
        'submitted_at' => '2026-07-15 12:00:00',
    ]);
    createContactSubmissionForEnhancements([
        'name' => 'Target Wrong Date',
        'email' => 'target-wrong-date@example.com',
        'enquiry_type' => 'feedback',
        'submitted_at' => '2026-06-15 12:00:00',
    ]);
    createContactSubmissionForEnhancements([
        'name' => 'Unrelated Contact',
        'email' => 'unrelated@example.com',
        'enquiry_type' => 'feedback',
        'submitted_at' => '2026-07-15 12:00:00',
    ]);

    Livewire::test(ContactSubmissions::class)
        ->set('search', 'Target')
        ->set('enquiryType', 'feedback')
        ->set('dateFrom', '2026-07-10')
        ->set('dateTo', '2026-07-20')
        ->call('applyFilters')
        ->assertSee('Target Combined')
        ->assertDontSee('Target Wrong Category')
        ->assertDontSee('Target Wrong Date')
        ->assertDontSee('Unrelated Contact');
});
