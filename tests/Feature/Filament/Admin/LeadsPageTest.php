<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\TherapistLeadImportException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadAudit;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactResolver;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Leads;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-15 12:00:00'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function lpAdmin(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin);

    return $admin;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function lpLead(string $name, array $attributes = []): TherapistLead
{
    static $sequence = 0;
    $sequence++;
    $digits = '9617'.str_pad((string) $sequence, 7, '0', STR_PAD_LEFT);

    $lead = (new TherapistLead)->forceFill(array_merge([
        'name' => $name,
        'phone' => '+'.$digits,
        'phone_digits' => $digits,
        'status' => TherapistLeadStatus::NotContacted->value,
        'created_at' => now()->subDays(30),
        'updated_at' => now()->subDays(30),
    ], $attributes));
    $lead->save();

    return $lead;
}

/**
 * @return list<string>
 */
function lpNames(mixed $component): array
{
    return $component->instance()->leads->getCollection()->pluck('name')->all();
}

/**
 * A lead workbook with the "New leads" sheet between two sheets that must never be imported.
 *
 * @param  list<array<string, string|null>>  $rows
 * @param  list<string>|null  $headers
 */
function lpWorkbook(array $rows, ?array $headers = null): string
{
    $headers ??= ['ID', 'Name', 'Type', 'City', 'Region', 'Phone', 'WhatsApp', 'Instagram', 'Website', 'Source', 'Found', 'Status', 'Notes', 'Followers'];
    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('Summary')->fromArray([['Name', 'Phone', 'Instagram'], ['Summary Person', '+96170999001', 'summary_person']]);

    $sheet = $book->createSheet()->setTitle('New leads');

    foreach ($headers as $index => $header) {
        $sheet->setCellValue([$index + 1, 1], $header);
    }

    foreach ($rows as $offset => $row) {
        foreach ($headers as $index => $header) {
            if (($row[$header] ?? null) !== null) {
                $sheet->setCellValueExplicit([$index + 1, $offset + 2], (string) $row[$header], DataType::TYPE_STRING);
            }
        }
    }

    $book->createSheet()->setTitle('Rejected by model')->fromArray([['Name', 'Phone', 'Instagram'], ['Rejected Person', '+96170999002', 'rejected_person']]);

    $base = (string) tempnam(sys_get_temp_dir(), 'leadspage');
    $path = $base.'.xlsx';
    (new Xlsx($book))->save($path);
    register_shutdown_function(static function () use ($base, $path): void {
        @unlink($base);
        @unlink($path);
    });

    return $path;
}

function lpUpload(string $path, string $name = 'theralink_leads_2026-11-15.xlsx'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
}

/* ── Access ─────────────────────────────────────────────────────── */

it('lets an admin open the page with the import and add buttons', function (): void {
    lpAdmin();
    lpLead('Cedar Physio');

    $this->get(Leads::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('Import leads')
        ->assertSee('Add lead')
        ->assertSee('Cedar Physio')
        ->assertSee('Total leads');
});

it('refuses therapists and patients', function (string $role): void {
    $this->actingAs(User::factory()->{$role}()->create());

    expect($this->get(Leads::getUrl(panel: 'admin'))->status())->toBeIn([302, 403]);
    Livewire::test(Leads::class)->assertForbidden();
})->with(['therapist', 'patient']);

it('redirects guests to the login page', function (): void {
    $this->get(Leads::getUrl(panel: 'admin'))->assertRedirect();
});

it('refuses import and bulk actions once the user is no longer an admin', function (string $method): void {
    $admin = lpAdmin();
    $lead = lpLead('Target');
    $component = Livewire::test(Leads::class)
        ->set('selectedIds', [(int) $lead->id])
        ->set('bulkStatus', TherapistLeadStatus::Contacted->value)
        ->set('bulkFollowUpDate', '2026-12-01');

    $admin->forceFill(['role' => 'therapist'])->save();

    $component->call($method)->assertForbidden();

    expect(TherapistLead::query()->whereKey($lead->id)->exists())->toBeTrue()
        ->and($lead->refresh()->status)->toBe(TherapistLeadStatus::NotContacted);
})->with(['previewImport', 'confirmImport', 'applyBulkStatus', 'applyBulkFollowUp', 'clearBulkFollowUp', 'exportSelected', 'bulkDeleteSelected']);

/* ── Filters ────────────────────────────────────────────────────── */

it('filters by each control', function (string $property, mixed $value, array $expected): void {
    lpAdmin();
    lpLead('Cedar Physio', ['phone' => '+96170111001', 'phone_digits' => '96170111001', 'city' => 'Beirut', 'region' => 'Achrafieh', 'type' => TherapistLeadType::Clinic->value, 'source' => TherapistLeadSource::GoogleMaps->value, 'import_batch' => '2026-11-08', 'instagram_handle' => 'cedar.physio']);
    lpLead('Mountain Rehab', ['phone' => '+96170111002', 'phone_digits' => '96170111002', 'city' => 'Jounieh', 'region' => 'Keserwan', 'type' => TherapistLeadType::Independent->value, 'source' => TherapistLeadSource::Referral->value, 'status' => TherapistLeadStatus::Contacted->value, 'follow_up_date' => '2026-11-10']);
    lpLead('Insta Only', ['phone' => null, 'phone_digits' => null, 'instagram_handle' => 'insta.only', 'import_batch' => '2026-11-15', 'city' => 'Tripoli']);
    lpLead('Mail Only', ['phone' => null, 'phone_digits' => null, 'email' => 'front.desk@mail-only.example', 'city' => 'Byblos']);

    $component = Livewire::test(Leads::class)->set($property, $value);

    expect(lpNames($component))->toEqualCanonicalizing($expected);
})->with([
    'search by name' => ['search', 'cedar', ['Cedar Physio']],
    'search by Instagram' => ['search', '@insta.on', ['Insta Only']],
    'search by city' => ['search', 'jounieh', ['Mountain Rehab']],
    'search by email' => ['search', 'Mail-Only.Example', ['Mail Only']],
    'search by phone digits' => ['search', '70 111 00', ['Cedar Physio', 'Mountain Rehab']],
    'status' => ['status', 'contacted', ['Mountain Rehab']],
    'source' => ['source', 'google_maps', ['Cedar Physio']],
    'overdue' => ['overdueOnly', true, ['Mountain Rehab']],
    'type' => ['type', 'independent', ['Mountain Rehab']],
    'region' => ['region', 'Achrafieh', ['Cedar Physio']],
    'import batch' => ['importBatch', '2026-11-15', ['Insta Only']],
    'Instagram only' => ['contactMethod', 'instagram_only', ['Insta Only']],
    'email only' => ['contactMethod', 'email_only', ['Mail Only']],
    'has phone' => ['contactMethod', 'phone', ['Cedar Physio', 'Mountain Rehab']],
]);

it('clears every filter and ignores unknown filter values', function (): void {
    lpAdmin();
    lpLead('One');
    lpLead('Two', ['status' => TherapistLeadStatus::Contacted->value]);

    $component = Livewire::test(Leads::class)
        ->set('status', 'contacted')
        ->set('search', 'Two');

    expect(lpNames($component))->toBe(['Two']);

    $component->call('clearFilters');
    expect(lpNames($component))->toEqualCanonicalizing(['One', 'Two'])
        ->and($component->get('status'))->toBe('all');

    $component->set('status', 'bogus');
    expect($component->get('status'))->toBe('all');
});

it('sorts by each sortable column and toggles the direction', function (string $column, array $ascending): void {
    lpAdmin();
    lpLead('Beta', ['followers' => 500, 'found_at' => '2026-11-02', 'follow_up_date' => '2026-12-02', 'status' => TherapistLeadStatus::Interested->value]);
    lpLead('alpha', ['followers' => 1200, 'found_at' => '2026-11-01', 'follow_up_date' => '2026-12-03', 'status' => TherapistLeadStatus::Subscribed->value]);
    lpLead('Gamma', ['followers' => 90, 'found_at' => '2026-11-03', 'follow_up_date' => '2026-12-01', 'status' => TherapistLeadStatus::NotContacted->value]);

    $component = Livewire::test(Leads::class)->call('sortBy', $column);

    expect($component->get('sort'))->toBe($column)
        ->and($component->get('direction'))->toBe('asc')
        ->and(lpNames($component))->toBe($ascending);

    $component->call('sortBy', $column);

    expect($component->get('direction'))->toBe('desc')
        ->and(lpNames($component))->toBe(array_reverse($ascending));
    $component->assertSeeHtml('<option value="'.$column.'" selected>')
        ->assertSeeHtml('Sorted descending. Sort ascending');

    if (in_array($column, ['name', 'status', 'follow_up_date'], true)) {
        $component->assertSeeHtml('aria-sort="descending"');
    }
})->with([
    'name' => ['name', ['alpha', 'Beta', 'Gamma']],
    'followers' => ['followers', ['Gamma', 'Beta', 'alpha']],
    'found' => ['found_at', ['alpha', 'Beta', 'Gamma']],
    'follow-up' => ['follow_up_date', ['Gamma', 'Beta', 'alpha']],
    'status' => ['status', ['Gamma', 'Beta', 'alpha']],
]);

it('keeps the Sort by select and the header sort on the same column and direction', function (): void {
    lpAdmin();
    lpLead('Beta', ['followers' => 500]);
    lpLead('alpha', ['followers' => 1200]);
    lpLead('Gamma', ['followers' => 90]);

    $component = Livewire::test(Leads::class)->set('sort', 'followers');

    expect($component->get('direction'))->toBe('asc')
        ->and(lpNames($component))->toBe(['Gamma', 'Beta', 'alpha']);

    $component->call('toggleSortDirection');
    expect($component->get('direction'))->toBe('desc')
        ->and(lpNames($component))->toBe(['alpha', 'Beta', 'Gamma']);

    $component->call('sortBy', 'name')
        ->assertSet('sort', 'name')
        ->assertSet('direction', 'asc')
        ->assertSeeHtml('<option value="name" selected>')
        ->assertSeeHtml('aria-sort="ascending"');

    $component->set('sort', 'status')->assertSeeHtml('<option value="status" selected>');

    $component->set('sort', 'phone_digits')
        ->assertSet('sort', '')
        ->assertSet('direction', 'asc')
        ->call('toggleSortDirection')
        ->assertSet('direction', 'asc')
        ->assertDontSeeHtml('aria-sort=');
});

it('ignores a sort column outside the whitelist', function (): void {
    lpAdmin();

    Livewire::test(Leads::class)
        ->call('sortBy', 'phone_digits')
        ->assertSet('sort', '');
});

/* ── Pagination ─────────────────────────────────────────────────── */

it('pages with numbered buttons, continues row numbers, and honours the per page choice', function (): void {
    lpAdmin();

    foreach (range(1, 30) as $index) {
        lpLead(sprintf('Lead %02d', $index));
    }

    $component = Livewire::test(Leads::class)->call('sortBy', 'name');

    expect(lpNames($component))->toHaveCount(25)
        ->and(lpNames($component)[0])->toBe('Lead 01');
    $component->assertSee('Showing 1 to 25 of 30 leads');

    $component->call('goToLeadsPage', 2);

    expect(lpNames($component))->toBe(['Lead 26', 'Lead 27', 'Lead 28', 'Lead 29', 'Lead 30']);
    $component->assertSee('Showing 26 to 30 of 30 leads')
        ->assertSeeHtml('<span class="leads-page__row-number">#26</span>')
        ->assertSeeHtml('aria-current="page"');

    $component->set('perPage', 50);

    expect(lpNames($component))->toHaveCount(30)
        ->and($component->instance()->leads->currentPage())->toBe(1);

    $component->set('perPage', 7);
    expect($component->get('perPage'))->toBe(25);
});

it('resets the page and the selection when a filter changes', function (): void {
    lpAdmin();

    foreach (range(1, 30) as $index) {
        lpLead(sprintf('Lead %02d', $index));
    }

    $component = Livewire::test(Leads::class)->call('goToLeadsPage', 2);
    $id = (int) $component->instance()->leads->getCollection()->first()->id;
    $component->set('selectedIds', [(string) $id]);

    expect($component->get('selectedIds'))->toBe([$id]);

    $component->set('search', 'Lead');

    expect($component->instance()->leads->currentPage())->toBe(1)
        ->and($component->get('selectedIds'))->toBe([]);
});

it('removes one filter from its chip and keeps the others', function (): void {
    lpAdmin();
    lpLead('Cedar Physio', ['type' => TherapistLeadType::Clinic->value, 'status' => TherapistLeadStatus::Contacted->value, 'region' => 'Achrafieh']);
    lpLead('Mountain Rehab', ['type' => TherapistLeadType::Clinic->value]);
    lpLead('Solo', ['type' => TherapistLeadType::Independent->value, 'status' => TherapistLeadStatus::Contacted->value]);

    $component = Livewire::test(Leads::class)
        ->set('status', TherapistLeadStatus::Contacted->value)
        ->set('type', TherapistLeadType::Clinic->value)
        ->set('region', 'Achrafieh');

    expect(lpNames($component))->toBe(['Cedar Physio'])
        ->and(array_column($component->instance()->activeFilterChips(), 'key'))->toBe(['status', 'type', 'region'])
        ->and($component->instance()->moreFiltersActiveCount())->toBe(2)
        ->and($component->instance()->panelFiltersActiveCount())->toBe(3);

    $component->assertSeeHtml('wire:click="removeFilter(\'region\')"')
        ->assertSee('Remove filter Status: Contacted')
        ->assertSee('More filters (2)');

    $component->call('removeFilter', 'region');

    expect($component->get('region'))->toBe('all')
        ->and($component->get('status'))->toBe(TherapistLeadStatus::Contacted->value)
        ->and($component->get('type'))->toBe(TherapistLeadType::Clinic->value)
        ->and(lpNames($component))->toBe(['Cedar Physio']);

    $component->call('removeFilter', 'status');
    expect(lpNames($component))->toEqualCanonicalizing(['Cedar Physio', 'Mountain Rehab']);

    $component->call('removeFilter', 'bogus')->call('removeFilter', 'type');
    expect(lpNames($component))->toHaveCount(3)
        ->and($component->instance()->activeFilterChips())->toBe([]);
    $component->assertDontSeeHtml('aria-label="Active filters"');
});

/* ── Stat cards ─────────────────────────────────────────────────── */

it('applies the filter of a clicked stat card', function (): void {
    lpAdmin();
    lpLead('Old Contacted', ['status' => TherapistLeadStatus::Contacted->value]);
    lpLead('Old Interested', ['status' => TherapistLeadStatus::Interested->value, 'follow_up_date' => '2026-11-01']);
    lpLead('Old Subscribed', ['status' => TherapistLeadStatus::Subscribed->value]);
    lpLead('Fresh', ['created_at' => now()->subDays(2)]);

    $component = Livewire::test(Leads::class);
    $component->assertSee('New this week');

    $component->call('filterByCard', 'contacted');
    expect(lpNames($component))->toBe(['Old Contacted']);
    $component->assertSeeHtml('aria-pressed="true"');

    $component->call('filterByCard', 'interested');
    expect(lpNames($component))->toBe(['Old Interested']);

    $component->call('filterByCard', 'subscribed');
    expect(lpNames($component))->toBe(['Old Subscribed']);

    $component->call('filterByCard', 'overdue');
    expect(lpNames($component))->toBe(['Old Interested'])
        ->and($component->get('overdueOnly'))->toBeTrue()
        ->and($component->get('status'))->toBe('all');

    $component->call('filterByCard', 'new_this_week');
    expect(lpNames($component))->toBe(['Fresh'])
        ->and($component->instance()->activeCard())->toBe('new_this_week');

    $component->call('filterByCard', 'total');
    expect(lpNames($component))->toHaveCount(4)
        ->and($component->instance()->activeCard())->toBe('total');
});

/* ── Inline edits ───────────────────────────────────────────────── */

it('changes status and follow-up date inline', function (): void {
    lpAdmin();
    $lead = lpLead('Inline');

    Livewire::test(Leads::class)
        ->call('updateLeadStatus', (int) $lead->id, TherapistLeadStatus::Interested->value)
        ->call('updateLeadFollowUp', (int) $lead->id, '2026-12-01');

    $lead->refresh();

    expect($lead->status)->toBe(TherapistLeadStatus::Interested)
        ->and($lead->follow_up_date?->format('Y-m-d'))->toBe('2026-12-01')
        ->and($lead->last_contacted_at)->not->toBeNull();

    Livewire::test(Leads::class)
        ->call('updateLeadStatus', (int) $lead->id, 'bogus')
        ->call('updateLeadFollowUp', (int) $lead->id, 'not-a-date')
        ->call('updateLeadFollowUp', (int) $lead->id, '');

    $lead->refresh();

    expect($lead->status)->toBe(TherapistLeadStatus::Interested)
        ->and($lead->follow_up_date)->toBeNull();
});

it('shows the phone but no WhatsApp link for a landline lead', function (): void {
    lpAdmin();
    lpLead('Landline Clinic', ['phone' => '+9611234567', 'phone_digits' => '9611234567']);
    lpLead('Mobile Clinic', ['phone' => '+96170123456', 'phone_digits' => '96170123456', 'instagram_handle' => 'mobile.clinic']);

    Livewire::test(Leads::class)
        ->assertSeeHtml('https://wa.me/96170123456')
        ->assertDontSeeHtml('https://wa.me/9611234567')
        ->assertSeeHtml('https://www.instagram.com/mobile.clinic')
        ->assertSeeHtml('rel="noopener noreferrer"');
});

/* ── Bulk actions ───────────────────────────────────────────────── */

it('selects every lead on the page and applies bulk status and follow-up changes', function (): void {
    lpAdmin();
    $a = lpLead('A');
    $b = lpLead('B');
    $other = lpLead('Other');

    $component = Livewire::test(Leads::class)->set('selectPage', true);
    expect($component->get('selectedIds'))->toEqualCanonicalizing([(int) $a->id, (int) $b->id, (int) $other->id]);

    $component->set('selectedIds', [(string) $a->id, (string) $b->id, 'junk', '-4'])
        ->assertSet('selectedIds', [(int) $a->id, (int) $b->id])
        ->assertSet('selectPage', false)
        ->assertSeeHtml('<strong>2</strong> leads selected')
        ->set('bulkStatus', TherapistLeadStatus::Contacted->value)
        ->call('applyBulkStatus')
        ->assertSet('selectedIds', []);

    expect(TherapistLead::query()->where('status', TherapistLeadStatus::Contacted->value)->pluck('name')->sort()->values()->all())->toBe(['A', 'B']);

    $component->set('selectedIds', [(string) $a->id])
        ->set('bulkFollowUpDate', '2026-12-05')
        ->call('applyBulkFollowUp');

    expect($a->refresh()->follow_up_date?->format('Y-m-d'))->toBe('2026-12-05');

    $component->set('selectedIds', [(string) $a->id])->call('clearBulkFollowUp');

    expect($a->refresh()->follow_up_date)->toBeNull()
        ->and(AuditLog::query()->where('action', TherapistLeadAudit::BULK_UPDATED)->count())->toBe(3);
});

it('asks for a status before a bulk status change', function (): void {
    lpAdmin();
    $lead = lpLead('A');

    Livewire::test(Leads::class)
        ->set('selectedIds', [(string) $lead->id])
        ->call('applyBulkStatus')
        ->assertHasErrors('bulkStatus')
        ->call('applyBulkFollowUp')
        ->assertHasErrors('bulkFollowUpDate');
});

it('bulk deletes the selection after the count confirmation', function (): void {
    lpAdmin();
    $a = lpLead('A');
    $b = lpLead('B');
    lpLead('Keep');

    Livewire::test(Leads::class)
        ->set('selectedIds', [(string) $a->id, (string) $b->id])
        ->assertSee('Permanently delete 2 leads? This cannot be undone.')
        ->call('bulkDeleteSelected')
        ->assertDispatched('close-bulk-delete-modal')
        ->assertSet('selectedIds', []);

    expect(TherapistLead::query()->pluck('name')->all())->toBe(['Keep'])
        ->and(AuditLog::query()->where('action', TherapistLeadAudit::BULK_DELETED)->exists())->toBeTrue();
});

it('exports the selection as an xlsx download', function (): void {
    lpAdmin();
    $lead = lpLead('Exported');

    Livewire::test(Leads::class)
        ->set('selectedIds', [(string) $lead->id])
        ->call('exportSelected')
        ->assertFileDownloaded('theralink-leads-2026-11-15.xlsx');

    expect(AuditLog::query()->where('action', TherapistLeadAudit::EXPORTED)->exists())->toBeTrue();
});

it('deletes a single lead through the delete action and logs it', function (): void {
    $admin = lpAdmin();
    $lead = lpLead('Gone');

    Livewire::test(Leads::class)
        ->call('confirmDeleteLead', (int) $lead->id)
        ->assertDispatched('close-delete-lead-modal');

    $log = AuditLog::query()->where('action', TherapistLeadAudit::DELETED)->first();

    expect(TherapistLead::query()->count())->toBe(0)
        ->and($log)->not->toBeNull()
        ->and((int) $log->user_id)->toBe((int) $admin->id);
});

/* ── Import ─────────────────────────────────────────────────────── */

it('previews an uploaded workbook and imports it on confirm', function (): void {
    lpAdmin();
    lpLead('Existing', ['phone' => '+96170555666', 'phone_digits' => '96170555666']);
    $path = lpWorkbook([
        ['ID' => '1', 'Name' => 'Cedar Physio', 'Phone' => '+96171222333', 'City' => 'Beirut', 'Source' => 'Google Maps'],
        ['ID' => '2', 'Name' => 'Insta Clinic', 'Instagram' => 'https://www.instagram.com/insta.clinic/', 'Phone' => 'not a phone'],
        ['ID' => '3', 'Name' => 'Existing Again', 'Phone' => '+96170555666'],
        ['ID' => '4', 'Name' => 'No Contact'],
    ]);

    $component = Livewire::test(Leads::class)
        ->set('importFile', lpUpload($path))
        ->assertHasNoErrors();

    $preview = $component->get('importPreview');

    expect($preview['counts'])->toMatchArray(['new' => 2, 'duplicate' => 1, 'already_therapist' => 0, 'invalid' => 1, 'total' => 4])
        ->and($preview['invalid'][0]['row'])->toBe(5)
        ->and($preview['duplicates'][0]['reason'])->not->toBe('')
        ->and($preview['warning_count'])->toBe(1)
        ->and(TherapistLead::query()->count())->toBe(1);

    $component->assertSee('Already a therapist')
        ->assertSee('Imported with a field left out')
        ->assertSee('Row 5');

    $component->call('confirmImport')
        ->assertSet('importPreview', null)
        ->assertSet('importFile', null);

    expect($component->get('importResult'))->toMatchArray(['created' => 2, 'skipped_duplicates' => 1, 'invalid' => 1])
        ->and(TherapistLead::query()->pluck('name')->sort()->values()->all())->toBe(['Cedar Physio', 'Existing', 'Insta Clinic'])
        ->and(TherapistLead::query()->where('name', 'Summary Person')->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', TherapistLeadAudit::IMPORTED)->exists())->toBeTrue();

    $component->assertSee('Import finished');
});

it('refuses a file that is not an xlsx workbook', function (string $name): void {
    lpAdmin();

    Livewire::test(Leads::class)
        ->set('importFile', UploadedFile::fake()->createWithContent($name, "Name,Phone\nA,+96170111222\n"))
        ->assertHasErrors('importFile')
        ->assertSet('importPreview', null);

    expect(TherapistLead::query()->count())->toBe(0);
})->with(['leads.csv', 'leads.txt']);

it('refuses a renamed non-xlsx file with the reader message', function (): void {
    lpAdmin();

    Livewire::test(Leads::class)
        ->set('importFile', UploadedFile::fake()->createWithContent('leads.xlsx', "Name,Phone\nA,+96170111222\n"))
        ->assertSet('importPreview', null)
        ->assertSet('importError', TherapistLeadImportException::unreadable()->getMessage())
        ->call('confirmImport')
        ->assertSet('importResult', null);

    expect(TherapistLead::query()->count())->toBe(0);
});

it('refuses a file larger than the configured limit', function (): void {
    lpAdmin();
    $maxKb = (int) config('therapist_leads.import.max_file_kb');

    Livewire::test(Leads::class)
        ->set('importFile', UploadedFile::fake()->create('big.xlsx', $maxKb + 1))
        ->assertHasErrors(['importFile' => 'max']);
});

it('shows the reader message when the lead sheet is missing columns', function (): void {
    lpAdmin();
    $path = lpWorkbook([['Name' => 'A', 'Phone' => '+96170111222']], ['Name', 'Phone']);

    Livewire::test(Leads::class)
        ->set('importFile', lpUpload($path))
        ->assertSet('importPreview', null)
        ->assertSet('importError', 'The "New leads" sheet is missing these columns: Instagram.')
        ->assertSee('missing these columns: Instagram');
});

it('clears the upload when the import modal closes', function (): void {
    lpAdmin();
    $path = lpWorkbook([['Name' => 'A', 'Phone' => '+96170111222']]);

    Livewire::test(Leads::class)
        ->set('importFile', lpUpload($path))
        ->call('resetImport')
        ->assertSet('importFile', null)
        ->assertSet('importPreview', null)
        ->call('confirmImport')
        ->assertHasErrors('importFile');

    expect(TherapistLead::query()->count())->toBe(0);
});

/* ── Escaping ───────────────────────────────────────────────────── */

it('escapes lead names and notes', function (): void {
    lpAdmin();
    lpLead('<script>alert(1)</script>', ['notes' => '<img src=x onerror=alert(2)> note', 'city' => '<b>City</b>']);

    $this->get(Leads::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('<img src=x onerror=alert(2)>', false)
        ->assertDontSee('<b>City</b>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

/* ── Create and edit ────────────────────────────────────────────── */

it('creates a lead with only an Instagram handle and the new fields', function (): void {
    lpAdmin();

    Livewire::test(Leads::class)
        ->set('createData.name', 'Insta Physio')
        ->set('createData.instagram_handle', '@Insta.Physio')
        ->set('createData.type', TherapistLeadType::Clinic->value)
        ->set('createData.city', 'Beirut')
        ->set('createData.region', 'Hamra')
        ->set('createData.website', 'https://insta-physio.example')
        ->set('createData.followers', '1500')
        ->set('createData.found_at', '2026-11-10')
        ->call('createLead')
        ->assertHasNoErrors()
        ->assertDispatched('close-create-lead-modal');

    $lead = TherapistLead::query()->sole();

    expect($lead->phone)->toBeNull()
        ->and($lead->instagram_handle)->toBe('insta.physio')
        ->and($lead->type)->toBe(TherapistLeadType::Clinic)
        ->and($lead->followers)->toBe(1500)
        ->and($lead->found_at?->format('Y-m-d'))->toBe('2026-11-10');
});

it('requires a phone, an Instagram handle or an email on create', function (): void {
    lpAdmin();

    Livewire::test(Leads::class)
        ->set('createData.name', 'Nobody')
        ->call('createLead')
        ->assertHasErrors(['createData.phone' => 'required_without_all'])
        ->assertSee('Enter a phone number, an Instagram handle or an email address.');

    expect(TherapistLead::query()->count())->toBe(0);
});

it('creates a lead with only an email', function (): void {
    lpAdmin();

    Livewire::test(Leads::class)
        ->set('createData.name', 'Mail Physio')
        ->set('createData.email', 'Hello@Mail-Physio.Example')
        ->call('createLead')
        ->assertHasNoErrors()
        ->assertDispatched('close-create-lead-modal');

    $lead = TherapistLead::query()->sole();

    expect($lead->phone)->toBeNull()
        ->and($lead->instagram_handle)->toBeNull()
        ->and($lead->email)->toBe('hello@mail-physio.example');
});

it('reports an invalid email on the email field', function (): void {
    lpAdmin();

    Livewire::test(Leads::class)
        ->set('createData.name', 'Bad Mail')
        ->set('createData.email', 'not-an-email')
        ->call('createLead')
        ->assertHasErrors('createData.email')
        ->assertSee('Email address is not valid.');

    expect(TherapistLead::query()->count())->toBe(0);
});

it('maps a duplicate email to the email field on create and edit, ignoring case', function (): void {
    lpAdmin();
    lpLead('First', ['email' => 'taken@mail.example']);
    $other = lpLead('Other');

    Livewire::test(Leads::class)
        ->set('createData.name', 'Second')
        ->set('createData.email', 'TAKEN@mail.example')
        ->call('createLead')
        ->assertHasErrors(['createData.email'])
        ->assertSee('This email is already a lead.');

    Livewire::test(Leads::class)
        ->call('submitEditLeadFromClient', (int) $other->id, [
            'name' => 'Other',
            'phone' => (string) $other->phone,
            'email' => 'Taken@Mail.Example',
            'status' => TherapistLeadStatus::NotContacted->value,
        ])
        ->assertHasErrors('editData.email')
        ->assertDispatched('lead-edit-errors', errors: ['email' => 'This email is already a lead.']);

    expect(TherapistLead::query()->count())->toBe(2)
        ->and($other->refresh()->email)->toBeNull();
});

it('maps duplicate Instagram handles to the Instagram field', function (): void {
    lpAdmin();
    lpLead('First', ['instagram_handle' => 'taken.handle']);

    Livewire::test(Leads::class)
        ->set('createData.name', 'Second')
        ->set('createData.instagram_handle', 'taken.handle')
        ->call('createLead')
        ->assertHasErrors('createData.instagram_handle');
});

it('edits a lead to Instagram only and reports a missing contact on the edit form', function (): void {
    lpAdmin();
    $lead = lpLead('Editable', ['notes' => str_repeat('Long note ', 30)]);

    Livewire::test(Leads::class)
        ->call('submitEditLeadFromClient', (int) $lead->id, [
            'name' => 'Edited',
            'phone' => '',
            'instagram_handle' => 'edited.handle',
            'status' => TherapistLeadStatus::Interested->value,
            'city' => 'Saida',
            'followers' => 42,
            'injected' => 'ignored',
        ])
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-lead-modal');

    $lead->refresh();

    expect($lead->name)->toBe('Edited')
        ->and($lead->phone)->toBeNull()
        ->and($lead->instagram_handle)->toBe('edited.handle')
        ->and($lead->city)->toBe('Saida')
        ->and($lead->followers)->toBe(42);

    Livewire::test(Leads::class)
        ->call('submitEditLeadFromClient', (int) $lead->id, ['name' => 'Edited', 'phone' => '', 'instagram_handle' => '', 'email' => '', 'status' => 'contacted'])
        ->assertHasErrors('editData.phone')
        ->assertDispatched('lead-edit-errors', errors: ['phone' => TherapistLeadContactResolver::MESSAGE_CONTACT_REQUIRED]);

    expect($lead->refresh()->instagram_handle)->toBe('edited.handle');

    Livewire::test(Leads::class)
        ->call('submitEditLeadFromClient', (int) $lead->id, ['name' => 'Edited', 'phone' => '', 'instagram_handle' => '', 'email' => 'Edited@Mail.Example', 'status' => 'contacted'])
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-lead-modal');

    expect($lead->refresh()->instagram_handle)->toBeNull()
        ->and($lead->email)->toBe('edited@mail.example');
});

it('truncates notes in the row and keeps the full text in the title', function (): void {
    lpAdmin();
    config(['therapist_leads.notes_preview_length' => 20]);
    lpLead('Noted', ['notes' => 'This note is much longer than twenty characters']);

    Livewire::test(Leads::class)
        ->assertSeeHtml('title="This note is much longer than twenty characters"')
        ->assertSee('This note is much lo...');
});

/* ── View details ───────────────────────────────────────────────── */

/**
 * @return array<string, array<string, mixed>>
 */
function lpRowsPayload(string $html): array
{
    preg_match('#<script[^>]*id="therapist-leads-rows-payload"[^>]*>(.*?)</script>#s', $html, $matches);

    return json_decode($matches[1] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
}

it('renders a View details button for each row', function (): void {
    lpAdmin();
    lpLead('Alpha Clinic');
    lpLead('Beta Clinic');

    $this->get(Leads::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee('aria-label="View details for Alpha Clinic"', false)
        ->assertSee('aria-label="View details for Beta Clinic"', false)
        ->assertSee('Edit lead');
});

it('puts every detail field in the rows payload and escapes markup', function (): void {
    lpAdmin();
    $lead = lpLead('<script>alert(1)</script>', [
        'phone' => '+96170123456',
        'phone_digits' => '96170123456',
        'instagram_handle' => 'detail.clinic',
        'email' => 'desk@detail.example.com',
        'website' => 'https://detail.example.com',
        'city' => 'Beirut',
        'region' => 'Mount Lebanon',
        'followers' => 12345,
        'found_at' => '2026-11-01',
        'import_batch' => 'batch-7',
        'external_id' => 'ext-99',
        'notes' => "<img src=x onerror=alert(2)>\nSecond line",
    ]);

    $response = $this->get(Leads::getUrl(panel: 'admin'))->assertOk();
    $row = lpRowsPayload($response->getContent())[(string) $lead->id];

    expect($row['instagram_handle'])->toBe('detail.clinic')
        ->and($row['email'])->toBe('desk@detail.example.com')
        ->and($row['details']['email_url'])->toBe('mailto:desk@detail.example.com')
        ->and($row['city'])->toBe('Beirut')
        ->and($row['region'])->toBe('Mount Lebanon')
        ->and($row['notes'])->toBe("<img src=x onerror=alert(2)>\nSecond line")
        ->and($row['details']['followers_display'])->toBe('12,345')
        ->and($row['details']['found_display'])->toBe('1 Nov 2026')
        ->and($row['details']['meta_line'])->toBe('Beirut, Mount Lebanon')
        ->and($row['details']['record_line'])->toStartWith('Imported from batch batch-7 · File ID ext-99 · Added ')
        ->and($row['details']['tel_url'])->toBe('tel:+96170123456')
        ->and($row['details']['whatsapp_url'])->toBe('https://wa.me/96170123456')
        ->and($row['details']['instagram_url'])->toStartWith('https://www.instagram.com/detail.clinic')
        ->and($row['details']['website_url'])->toStartWith('https://detail.example.com')
        ->and($row['details']['status_label'])->toBe(TherapistLeadStatus::NotContacted->label());

    $response
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('<img src=x onerror=alert(2)>', false)
        ->assertDontSee('x-html', false);
});

it('gives no website URL for a non-http scheme and no WhatsApp URL for a landline', function (): void {
    lpAdmin();
    $lead = lpLead('Unsafe Links', [
        'phone' => '+9611234567',
        'phone_digits' => '9611234567',
        'website' => 'javascript:alert(1)',
    ]);

    $row = lpRowsPayload($this->get(Leads::getUrl(panel: 'admin'))->getContent())[(string) $lead->id];

    expect($row['details']['website_url'])->toBe('')
        ->and($row['details']['whatsapp_url'])->toBe('')
        ->and($row['details']['phone_display'])->not->toBe('');
});

it('renders a valid email as an escaped mailto link and an invalid one as plain escaped text', function (): void {
    lpAdmin();
    $lead = lpLead('Quote Clinic', ['phone' => null, 'phone_digits' => null, 'email' => "o'brien&co@clinic.example"]);
    $broken = lpLead('Broken Mail', ['phone' => null, 'phone_digits' => null, 'email' => '<b>javascript:alert(1)</b>']);

    $response = $this->get(Leads::getUrl(panel: 'admin'))->assertOk();
    $rows = lpRowsPayload($response->getContent());

    $response
        ->assertSee('href="mailto:o%27brien%26co@clinic.example"', false)
        ->assertSee('o&#039;brien&amp;co@clinic.example', false)
        ->assertDontSee("o'brien&co@clinic.example", false)
        ->assertDontSee('<b>javascript:alert(1)</b>', false)
        ->assertSee('&lt;b&gt;javascript:alert(1)&lt;/b&gt;', false)
        ->assertDontSee('href="mailto:&lt;b', false)
        ->assertSee('placeholder="Name, phone, Instagram, email or city"', false);

    expect($rows[(string) $lead->id]['details']['email_url'])->toBe('mailto:o%27brien%26co@clinic.example')
        ->and($rows[(string) $broken->id]['details']['email_url'])->toBe('')
        ->and($rows[(string) $broken->id]['email'])->toBe('<b>javascript:alert(1)</b>');
});

it('builds a tel: link only from a valid E.164 phone', function (): void {
    lpAdmin();
    $mobile = lpLead('Mobile', ['phone' => '+96170123456', 'phone_digits' => '96170123456']);
    $landline = lpLead('Landline', ['phone' => '+9611234567', 'phone_digits' => '9611234567']);
    $legacy = lpLead('Legacy', ['phone' => '70 123 999', 'phone_digits' => '70123999']);
    $injected = lpLead('Injected', ['phone' => '+96170111222;tel:evil', 'phone_digits' => '96170111222']);
    $none = lpLead('No Phone', ['phone' => null, 'phone_digits' => null, 'instagram_handle' => 'no.phone']);

    $rows = lpRowsPayload($this->get(Leads::getUrl(panel: 'admin'))->assertOk()->getContent());

    expect($rows[(string) $mobile->id]['details']['tel_url'])->toBe('tel:+96170123456')
        ->and($rows[(string) $landline->id]['details']['tel_url'])->toBe('tel:+9611234567')
        ->and($rows[(string) $legacy->id]['details']['tel_url'])->toBe('')
        ->and($rows[(string) $injected->id]['details']['tel_url'])->toBe('')
        ->and($rows[(string) $none->id]['details']['tel_url'])->toBe('');
});
