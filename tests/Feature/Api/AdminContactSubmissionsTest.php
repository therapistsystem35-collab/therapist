<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\Users\Models\User;

function createApiContactSubmission(array $overrides = []): ContactSubmission
{
    return ContactSubmission::query()->create(array_merge([
        'name' => 'Maya Contact',
        'email' => 'maya.contact@example.com',
        'phone' => '+961 70 555 444',
        'enquiry_type' => 'product_question',
        'subject' => 'Question about patient reporting',
        'message' => 'This is the complete private contact message.',
        'ip_address' => '198.51.100.77',
        'user_agent' => 'TheraLink Admin Test Browser',
        'submitted_at' => '2026-07-22 09:30:00',
    ], $overrides));
}

it('lists contact submissions for an admin without the private fields', function (): void {
    $admin = User::factory()->admin()->create();
    $submission = createApiContactSubmission();

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/contact-submissions')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'name', 'enquiry_type', 'enquiry_type_badge_variant', 'subject']],
            'meta' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to'],
            'enquiry_types' => [['value', 'label']],
        ])
        ->assertJsonPath('data.0.name', 'Maya Contact')
        ->assertJsonPath('data.0.enquiry_type', 'Product question')
        ->assertJsonPath('data.0.subject', 'Question about patient reporting')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('enquiry_types.0.value', 'request_access');

    expect($response->json('data.0.id'))->toBeString()
        ->and(EncryptedId::decode($response->json('data.0.id')))->toBe((int) $submission->id)
        ->and($response->json('data.0'))->not->toHaveKey('email')
        ->and($response->json('data.0'))->not->toHaveKey('message');
});

it('filters contact submissions by search, enquiry type, and a custom range', function (): void {
    $admin = User::factory()->admin()->create();
    createApiContactSubmission([
        'name' => 'Visible Person',
        'email' => 'visible.person@example.com',
        'enquiry_type' => 'feedback',
        'subject' => 'Visible subject',
        'submitted_at' => '2026-07-15 12:00:00',
    ]);
    createApiContactSubmission([
        'name' => 'Hidden Person',
        'email' => 'hidden.person@example.com',
        'enquiry_type' => 'other',
        'subject' => 'Hidden subject',
        'submitted_at' => '2026-06-15 12:00:00',
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/contact-submissions?search=VISIBLE.PERSON@EXAMPLE.COM')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Visible Person')
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($admin)
        ->getJson('/api/admin/contact-submissions?enquiry_type=other')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Hidden Person')
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($admin)
        ->getJson('/api/admin/contact-submissions?date_preset=custom&date_from=2026-07-10&date_to=2026-07-20')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Visible Person')
        ->assertJsonPath('meta.total', 1);
});

it('returns the second page of contact submissions', function (): void {
    $admin = User::factory()->admin()->create();

    foreach (range(1, 11) as $index) {
        createApiContactSubmission([
            'name' => 'Person '.$index,
            'email' => "person{$index}@example.com",
            'submitted_at' => now()->subMinutes($index),
        ]);
    }

    $this->actingAs($admin)
        ->getJson('/api/admin/contact-submissions?page=2')
        ->assertOk()
        ->assertJsonPath('meta.total', 11)
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonCount(1, 'data');
});

it('shows a submission, marks it viewed, and deletes it', function (): void {
    $admin = User::factory()->admin()->create();
    $submission = createApiContactSubmission();
    $id = EncryptedId::encode((int) $submission->id);

    $this->actingAs($admin)
        ->getJson('/api/admin/contact-submissions/'.rawurlencode($id))
        ->assertOk()
        ->assertJsonStructure(['data' => ['id', 'name', 'email', 'phone', 'enquiry_type', 'enquiry_type_badge_variant', 'subject', 'message', 'ip_address', 'user_agent', 'submitted_at']])
        ->assertJsonPath('data.email', 'maya.contact@example.com')
        ->assertJsonPath('data.phone', '+961 70 555 444')
        ->assertJsonPath('data.message', 'This is the complete private contact message.')
        ->assertJsonPath('data.ip_address', '198.51.100.77')
        ->assertJsonPath('data.user_agent', 'TheraLink Admin Test Browser')
        ->assertJsonPath('data.submitted_at', '2026-07-22 09:30');

    expect($submission->fresh()?->getAttribute('viewed_at'))->not->toBeNull();

    $this->actingAs($admin)
        ->deleteJson('/api/admin/contact-submissions/'.rawurlencode($id))
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(ContactSubmission::query()->find($submission->id))->toBeNull();
});

it('rejects a contact submission page number of zero', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/contact-submissions?page=0')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['page']);
});

it('refuses contact submissions to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();
    $submission = createApiContactSubmission();
    $id = EncryptedId::encode((int) $submission->id);

    $this->actingAs($therapist)->getJson('/api/admin/contact-submissions')->assertForbidden();
    $this->actingAs($therapist)->getJson('/api/admin/contact-submissions/'.rawurlencode($id))->assertForbidden();
    $this->actingAs($therapist)->deleteJson('/api/admin/contact-submissions/'.rawurlencode($id))->assertForbidden();
    expect($submission->fresh()?->getAttribute('viewed_at'))->toBeNull();
});

it('redirects the contact submissions page to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/contact-submissions')
        ->assertOk()->assertSee('id="root"', false);
});
