<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function (): void {
    $this->withoutVite();
});

it('stores the submitted lead and lists the formatted phone', function (): void {
    Carbon::setTestNow('2026-11-01 12:00:00');
    $admin = User::factory()->admin()->create();

    $created = $this->actingAs($admin)
        ->postJson('/api/admin/leads', [
            'name' => 'Dr. Jane Smith',
            'phone' => '+96170123456',
            'status' => 'contacted',
            'source' => 'referral',
            'follow_up_date' => '2026-10-01',
            'notes' => 'Called about the clinic plan.',
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);

    $lead = TherapistLead::query()->where('name', 'Dr. Jane Smith')->firstOrFail();

    expect($lead->phone)->toBe('+96170123456')
        ->and($lead->phone_digits)->toBe('96170123456')
        ->and($lead->follow_up_date?->toDateString())->toBe('2026-10-01')
        ->and($lead->notes)->toBe('Called about the clinic plan.');

    expect(EncryptedId::decode((string) $created->json('data.id')))->toBe((int) $lead->id);

    $this->getJson('/api/admin/leads?overdue=1')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'rows' => [['id', 'name', 'phone', 'phone_display', 'instagram_handle', 'email', 'website', 'status', 'status_label', 'badge', 'source', 'source_label', 'type', 'type_label', 'city', 'region', 'followers', 'found_at', 'import_batch', 'follow_up_date', 'follow_up_label', 'last_contacted_label', 'overdue', 'notes', 'notes_preview', 'contact_links' => ['tel', 'whatsapp', 'instagram', 'email', 'website']]],
                'stats' => ['total', 'new_this_week', 'contacted', 'interested', 'subscribed', 'overdue'],
                'status_options' => [['value', 'label']],
                'source_options' => [['value', 'label']],
                'type_options' => [['value', 'label']],
                'contact_options' => [['value', 'label']],
                'region_options',
                'batch_options',
                'per_page_options',
                'phone_countries',
                'filters' => ['search', 'status', 'source', 'type', 'region', 'batch', 'contact', 'overdue_only', 'new_this_week', 'sort', 'direction', 'per_page', 'has_active_filters'],
            ],
            'meta' => ['total', 'per_page', 'current_page', 'last_page'],
        ])
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('meta.per_page', 25)
        ->assertJsonPath('data.stats.overdue', 1)
        ->assertJsonPath('data.rows.0.name', 'Dr. Jane Smith')
        ->assertJsonPath('data.rows.0.phone_display', app(PhoneDisplayFormatter::class)->format('+96170123456'))
        ->assertJsonPath('data.rows.0.follow_up_label', 'Oct 1, 2026')
        ->assertJsonPath('data.rows.0.overdue', true)
        ->assertJsonPath('data.rows.0.source_label', 'Referral')
        ->assertJsonPath('data.rows.0.badge', 'info');

    $this->postJson('/api/admin/leads', [
        'name' => 'Duplicate',
        'phone' => '+96170123456',
        'status' => 'not_contacted',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'This number is already a lead.');

    expect(TherapistLead::query()->count())->toBe(1);

    $this->postJson('/api/admin/leads', [
        'name' => '',
        'phone' => '70123456',
        'status' => 'nope',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'Name is required.')
        ->assertJsonPath('errors.phone.0', 'Phone number must be in E.164 format.')
        ->assertJsonPath('errors.status.0', 'Please select a valid status.');

    Carbon::setTestNow();
});

it('rejects a phone already used by another lead and leaves the stored number', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->postJson('/api/admin/leads', [
        'name' => 'First',
        'phone' => '+96170111111',
        'status' => 'not_contacted',
    ])->assertCreated();

    $second = $this->postJson('/api/admin/leads', [
        'name' => 'Second',
        'phone' => '+96170222222',
        'status' => 'not_contacted',
    ])->assertCreated();

    $id = $second->json('data.id');

    $this->putJson('/api/admin/leads/'.$id, [
        'name' => 'Second updated',
        'phone' => '+96170111111',
        'status' => 'interested',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'This number is already a lead.');

    $stored = TherapistLead::query()->where('name', 'Second')->firstOrFail();
    expect($stored->phone)->toBe('+96170222222')
        ->and($stored->status->value)->toBe('not_contacted');

    $this->putJson('/api/admin/leads/'.$id, [
        'name' => 'Second updated',
        'phone' => '+96170333333',
        'status' => 'interested',
        'source' => null,
        'follow_up_date' => null,
        'notes' => null,
    ])->assertOk()
        ->assertJsonPath('data.updated', true);

    expect(TherapistLead::query()->where('name', 'Second updated')->value('phone'))->toBe('+96170333333');

    $this->deleteJson('/api/admin/leads/'.$id)
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(TherapistLead::query()->where('phone_digits', '96170333333')->exists())->toBeFalse();
});

it('forbids a therapist from leads', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)->getJson('/api/admin/leads')->assertForbidden();
    $this->postJson('/api/admin/leads', [
        'name' => 'Nope',
        'phone' => '+96170123456',
        'status' => 'not_contacted',
    ])->assertForbidden();
});

it('redirects leads to the react preview', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->get('/admin-dashboard/leads')->assertOk()->assertSee('id="root"', false);
});

it('lists leads imported with a google maps source', function (): void {
    $admin = User::factory()->admin()->create();

    TherapistLead::query()->create([
        'name' => 'Imported Lead',
        'phone' => '+96170123456',
        'phone_digits' => '96170123456',
        'status' => 'not_contacted',
        'source' => 'google_maps',
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/leads')
        ->assertOk()
        ->assertJsonPath('data.rows.0.source', 'google_maps')
        ->assertJsonPath('data.rows.0.source_label', 'Google Maps');
});

function leadRow(array $attributes = []): TherapistLead
{
    return TherapistLead::query()->create(array_merge([
        'name' => 'Lead '.fake()->unique()->numerify('####'),
        'phone' => null,
        'phone_digits' => null,
        'status' => 'not_contacted',
        'instagram_handle' => 'handle_'.fake()->unique()->numerify('####'),
    ], $attributes));
}

it('filters, sorts and sizes the list and keeps the stats over every lead', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    leadRow(['name' => 'Beta Clinic', 'type' => 'clinic', 'region' => 'Beirut', 'import_batch' => '2026-11-10', 'followers' => 5, 'status' => 'contacted']);
    leadRow(['name' => 'Alpha Solo', 'type' => 'independent', 'region' => 'North', 'phone' => '+96170123456', 'phone_digits' => '96170123456', 'instagram_handle' => null, 'followers' => 50, 'status' => 'subscribed']);
    leadRow(['name' => 'Gamma Mail', 'instagram_handle' => null, 'email' => 'gamma@example.com']);

    $this->getJson('/api/admin/leads?type=clinic')->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.rows.0.name', 'Beta Clinic')
        ->assertJsonPath('data.stats.total', 3)
        ->assertJsonPath('data.stats.subscribed', 1)
        ->assertJsonPath('data.filters.type', 'clinic')
        ->assertJsonPath('data.filters.has_active_filters', true)
        ->assertJsonPath('data.region_options.0.value', 'Beirut')
        ->assertJsonPath('data.batch_options.0.value', '2026-11-10');

    $this->getJson('/api/admin/leads?region=North')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/admin/leads?batch=2026-11-10')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/admin/leads?contact=email_only')->assertJsonPath('data.rows.0.name', 'Gamma Mail');
    $this->getJson('/api/admin/leads?contact=instagram_only')->assertJsonPath('data.rows.0.name', 'Beta Clinic');
    $this->getJson('/api/admin/leads?new_this_week=1')->assertJsonPath('meta.total', 3);

    $this->getJson('/api/admin/leads?sort=followers&direction=desc')
        ->assertJsonPath('data.rows.0.name', 'Alpha Solo')
        ->assertJsonPath('data.filters.sort', 'followers')
        ->assertJsonPath('data.filters.direction', 'desc');

    $this->getJson('/api/admin/leads?per_page=50')->assertJsonPath('meta.per_page', 50);
    $this->getJson('/api/admin/leads?per_page=7')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    $this->getJson('/api/admin/leads?sort=nope')->assertUnprocessable()->assertJsonValidationErrors('sort');
});

it('saves a lead with only an instagram handle or an email and names the duplicate field', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->postJson('/api/admin/leads', [
        'name' => 'Insta Only',
        'instagram_handle' => '@Insta.Only',
        'status' => 'not_contacted',
        'type' => 'clinic',
        'city' => 'Hamra',
        'region' => 'Beirut',
        'website' => 'https://insta.example.com',
        'followers' => 1200,
        'found_at' => '2026-11-01',
    ])->assertCreated();

    $this->postJson('/api/admin/leads', [
        'name' => 'Mail Only',
        'email' => 'Mail.Only@Example.com',
        'status' => 'not_contacted',
    ])->assertCreated();

    $insta = TherapistLead::query()->where('name', 'Insta Only')->firstOrFail();
    expect($insta->phone)->toBeNull()
        ->and($insta->instagram_handle)->toBe('insta.only')
        ->and($insta->followers)->toBe(1200)
        ->and(TherapistLead::query()->where('name', 'Mail Only')->value('email'))->toBe('mail.only@example.com');

    $this->postJson('/api/admin/leads', ['name' => 'Dup', 'instagram_handle' => 'insta.only', 'status' => 'not_contacted'])
        ->assertUnprocessable()->assertJsonValidationErrors('instagram_handle');
    $this->postJson('/api/admin/leads', ['name' => 'Dup', 'email' => 'mail.only@example.com', 'status' => 'not_contacted'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/api/admin/leads', ['name' => 'Nothing', 'status' => 'not_contacted'])
        ->assertUnprocessable()->assertJsonValidationErrors('phone');

    $this->getJson('/api/admin/leads?search=insta')->assertJsonPath('data.rows.0.contact_links.instagram', 'https://www.instagram.com/insta.only/')
        ->assertJsonPath('data.rows.0.contact_links.website', 'https://insta.example.com');
});

it('changes the status and follow-up date inline and stamps last contacted on a status change only', function (): void {
    Carbon::setTestNow('2026-11-05 10:00:00');
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $lead = leadRow(['phone' => '+96170123456', 'phone_digits' => '96170123456']);
    $id = EncryptedId::encode((int) $lead->id);

    $this->patchJson("/api/admin/leads/{$id}/follow-up", ['follow_up_date' => '2026-11-20'])
        ->assertOk()->assertJsonPath('data.updated', true);
    expect($lead->refresh()->follow_up_date?->toDateString())->toBe('2026-11-20')
        ->and($lead->last_contacted_at)->toBeNull();

    $this->patchJson("/api/admin/leads/{$id}/status", ['status' => 'interested'])->assertOk();
    expect($lead->refresh()->status->value)->toBe('interested')
        ->and($lead->last_contacted_at)->not->toBeNull();

    $this->patchJson("/api/admin/leads/{$id}/follow-up", ['follow_up_date' => null])->assertOk();
    expect($lead->refresh()->follow_up_date)->toBeNull();

    $this->patchJson("/api/admin/leads/{$id}/status", ['status' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->patchJson("/api/admin/leads/{$id}/follow-up", ['follow_up_date' => 'tomorrow'])->assertUnprocessable()->assertJsonValidationErrors('follow_up_date');
    $this->patchJson('/api/admin/leads/garbage/status', ['status' => 'contacted'])->assertNotFound();

    Carbon::setTestNow();
});

it('updates, deletes and exports a selection of leads', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $a = leadRow(['name' => 'A']);
    $b = leadRow(['name' => 'B']);
    $c = leadRow(['name' => 'C']);
    $ids = [EncryptedId::encode((int) $a->id), EncryptedId::encode((int) $b->id)];

    $this->postJson('/api/admin/leads/bulk-update', ['ids' => $ids, 'status' => 'contacted', 'change_follow_up' => true, 'follow_up_date' => '2026-12-01'])
        ->assertOk()->assertJsonPath('data.count', 2);
    expect($a->refresh()->status->value)->toBe('contacted')
        ->and($b->refresh()->follow_up_date?->toDateString())->toBe('2026-12-01')
        ->and($c->refresh()->status->value)->toBe('not_contacted');

    $this->postJson('/api/admin/leads/bulk-update', ['ids' => $ids])->assertUnprocessable()->assertJsonValidationErrors('ids');
    $this->postJson('/api/admin/leads/bulk-update', ['ids' => []])->assertUnprocessable()->assertJsonValidationErrors('ids');
    $this->postJson('/api/admin/leads/bulk-update', ['ids' => ['garbage'], 'status' => 'contacted'])->assertUnprocessable()->assertJsonValidationErrors('ids');

    $export = $this->post('/api/admin/leads/export', ['ids' => $ids], ['Accept' => 'application/json']);
    $export->assertOk();
    expect($export->headers->get('content-disposition'))->toContain('theralink-leads-')->toContain('.xlsx');
    expect(AuditLog::query()->where('new_values->format', 'xlsx')->exists())->toBeTrue();

    $this->postJson('/api/admin/leads/bulk-delete', ['ids' => $ids])->assertOk()->assertJsonPath('data.count', 2);
    expect(TherapistLead::query()->pluck('name')->all())->toBe(['C']);
});

it('imports an xlsx in two steps from the same server-side file', function (): void {
    Storage::fake('local');
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    leadRow(['name' => 'Existing', 'phone' => '+96170111222', 'phone_digits' => '96170111222', 'instagram_handle' => null]);

    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('New leads');
    $sheet->fromArray([
        ['Name', 'Type', 'City', 'Region', 'Phone', 'WhatsApp', 'Instagram', 'Website', 'Source', 'Found', 'Notes', 'Followers'],
        ['Fresh Clinic', 'Clinic', 'Hamra', null, '+961 70 333 444', null, null, null, 'Google Maps', '2026-11-10', null, null],
        ['Existing Again', 'Clinic', 'Beirut', null, '+961 70 111 222', null, null, null, null, null, null, null],
        ['No Contact', null, null, null, null, null, null, null, null, null, null, null],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'leads').'.xlsx';
    (new Xlsx($book))->save($path);
    $upload = new UploadedFile($path, 'weekly.xlsx', null, null, true);

    $preview = $this->postJson('/api/admin/leads/import/preview', ['file' => $upload])
        ->assertOk()
        ->assertJsonPath('data.file_name', 'weekly.xlsx')
        ->assertJsonPath('data.counts.new', 1)
        ->assertJsonPath('data.counts.duplicate', 1)
        ->assertJsonPath('data.counts.invalid', 1)
        ->assertJsonPath('data.new.0.name', 'Fresh Clinic')
        ->assertJsonStructure(['data' => ['token', 'batch', 'list_limit', 'counts' => ['new', 'duplicate', 'already_therapist', 'invalid', 'total']]]);

    expect(TherapistLead::query()->count())->toBe(1);

    $token = (string) $preview->json('data.token');
    $this->postJson('/api/admin/leads/import/confirm', ['token' => $token, 'file_name' => 'weekly.xlsx'])
        ->assertOk()
        ->assertJsonPath('data.counts.created', 1)
        ->assertJsonPath('data.counts.skipped_duplicates', 1)
        ->assertJsonPath('data.counts.invalid', 1);

    $fresh = TherapistLead::query()->where('name', 'Fresh Clinic')->firstOrFail();
    expect($fresh->status->value)->toBe('not_contacted')->and($fresh->import_batch)->not->toBeNull();
    expect(TherapistLead::query()->where('name', 'Existing')->value('city'))->toBe('Beirut');
    expect(AuditLog::query()->where('new_values->file', 'weekly.xlsx')->exists())->toBeTrue();

    $this->postJson('/api/admin/leads/import/confirm', ['token' => $token])
        ->assertUnprocessable()->assertJsonValidationErrors('token');
    $this->postJson('/api/admin/leads/import/confirm', ['token' => 'short'])
        ->assertUnprocessable()->assertJsonValidationErrors('token');
});

it('refuses a file that is not a lead workbook', function (): void {
    Storage::fake('local');
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->postJson('/api/admin/leads/import/preview', ['file' => UploadedFile::fake()->create('leads.csv', 4, 'text/csv')])
        ->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->postJson('/api/admin/leads/import/preview', [])->assertUnprocessable()->assertJsonValidationErrors('file');
});

it('forbids a therapist from every new lead endpoint', function (): void {
    $therapist = User::factory()->therapist()->create();
    $lead = leadRow();
    $id = EncryptedId::encode((int) $lead->id);
    $this->actingAs($therapist);

    $this->patchJson("/api/admin/leads/{$id}/status", ['status' => 'contacted'])->assertForbidden();
    $this->patchJson("/api/admin/leads/{$id}/follow-up", ['follow_up_date' => null])->assertForbidden();
    $this->postJson('/api/admin/leads/bulk-update', ['ids' => [$id], 'status' => 'contacted'])->assertForbidden();
    $this->postJson('/api/admin/leads/bulk-delete', ['ids' => [$id]])->assertForbidden();
    $this->postJson('/api/admin/leads/export', ['ids' => [$id]])->assertForbidden();
    $this->postJson('/api/admin/leads/import/preview', [])->assertForbidden();
    $this->postJson('/api/admin/leads/import/confirm', ['token' => str_repeat('a', 40)])->assertForbidden();
    expect(TherapistLead::query()->count())->toBe(1);
});

it('answers the drawer and card fields, and counts a follow-up as overdue only after its day', function (): void {
    Carbon::setTestNow('2026-11-01 12:00:00');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->postJson('/api/admin/leads', [
        'name' => 'Due Today',
        'phone' => '+96170123456',
        'status' => 'contacted',
        'follow_up_date' => '2026-11-01',
    ])->assertCreated();

    $this->getJson('/api/admin/leads')
        ->assertOk()
        ->assertJsonPath('data.rows.0.overdue', false)
        ->assertJsonPath('data.rows.0.record_line', 'Added 1 Nov 2026 · Updated 1 Nov 2026')
        ->assertJsonPath('data.rows.0.converted_user_id', null)
        ->assertJsonPath('data.rows.0.last_contacted_at_label', TherapistLead::query()->firstOrFail()->last_contacted_at?->format('j M Y, g:i A'))
        ->assertJsonPath('data.new_this_week_days', 7)
        ->assertJsonPath('data.import.sheet', 'New leads')
        ->assertJsonPath('data.import.max_file_kb', 5120);
});
