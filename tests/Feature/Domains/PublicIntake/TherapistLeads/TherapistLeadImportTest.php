<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\PublicIntake\TherapistLeads\Actions\ImportTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportDuplicateData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportPreviewData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRawRowData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportResultData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\TherapistLeadImportException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Services\TherapistLeadImportService;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadImportBatch;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadInstagramHandle;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadPhoneList;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadRowNormalizer;
use App\Domains\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

const TL_HEADERS = ['ID', 'Name', 'Type', 'City', 'Region', 'Phone', 'WhatsApp', 'Instagram', 'Website', 'Source', 'Found', 'Status', 'Notes', 'Followers'];

/**
 * One lead row for the fixture. Keys are the header names; a value of ['link' => url, 'text' => label]
 * writes a hyperlink cell.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function tlRow(array $overrides = []): array
{
    return array_merge([
        'ID' => '1',
        'Name' => 'Physio Clinic',
        'Type' => 'Clinic',
        'City' => 'Beirut',
        'Region' => 'Achrafieh',
        'Phone' => '+961 70 111 222',
        'WhatsApp' => null,
        'Instagram' => null,
        'Website' => null,
        'Source' => 'Google Maps',
        'Found' => '2026-11-10',
        'Status' => 'Contacted',
        'Notes' => 'From the weekly file',
        'Followers' => null,
    ], $overrides);
}

/**
 * Writes a workbook with the "New leads" sheet plus the "Summary" and "Rejected by model" sheets,
 * whose rows must never be imported. Returns the file path.
 *
 * @param  list<array<string, mixed>>  $rows
 * @param  list<string>|null  $headers
 */
function tlWorkbook(array $rows, ?array $headers = null, string $leadSheet = 'New leads'): string
{
    $headers ??= TL_HEADERS;
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('Summary');
    $sheet->fromArray([['Name', 'Phone', 'Instagram'], ['Summary Person', '+96170999001', 'summary_person']]);

    $leads = $book->createSheet();
    $leads->setTitle($leadSheet);
    tlFillSheet($leads, $headers, $rows);

    $rejected = $book->createSheet();
    $rejected->setTitle('Rejected by model');
    $rejected->fromArray([['Name', 'Phone', 'Instagram'], ['Rejected Person', '+96170999002', 'rejected_person']]);

    return tlSave($book);
}

/**
 * Writes the header row and the rows (keyed by header name, hyperlinks as in tlRow) to a sheet.
 *
 * @param  list<string>  $headers
 * @param  list<array<string, mixed>>  $rows
 */
function tlFillSheet(Worksheet $sheet, array $headers, array $rows): void
{
    foreach ($headers as $index => $header) {
        $sheet->setCellValue([$index + 1, 1], $header);
    }

    foreach ($rows as $offset => $row) {
        foreach ($headers as $index => $header) {
            $value = $row[$header] ?? null;
            $coordinate = [$index + 1, $offset + 2];

            if (is_array($value)) {
                $sheet->setCellValueExplicit($coordinate, $value['text'], DataType::TYPE_STRING);
                $sheet->getCell($coordinate)->getHyperlink()->setUrl($value['link']);
            } elseif ($value !== null) {
                $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
            }
        }
    }
}

/**
 * Writes a workbook with exactly the given sheets, in order: title => [headers, rows].
 *
 * @param  array<string, array{0: list<string>, 1: list<array<string, mixed>>}>  $sheets
 */
function tlSheetsWorkbook(array $sheets): string
{
    $book = new Spreadsheet;
    $first = true;

    foreach ($sheets as $title => [$headers, $rows]) {
        $sheet = $first ? $book->getActiveSheet() : $book->createSheet();
        $sheet->setTitle((string) $title);
        tlFillSheet($sheet, $headers, $rows);
        $first = false;
    }

    return tlSave($book);
}

/**
 * A workbook with a single sheet, as the merged and directory exports are.
 *
 * @param  list<string>  $headers
 * @param  list<array<string, mixed>>  $rows
 */
function tlSingleSheetWorkbook(string $title, array $headers, array $rows): string
{
    return tlSheetsWorkbook([$title => [$headers, $rows]]);
}

function tlSave(Spreadsheet $book): string
{
    $base = (string) tempnam(sys_get_temp_dir(), 'leads');
    $path = $base.'.xlsx';
    (new Xlsx($book))->save($path);
    register_shutdown_function(static function () use ($base, $path): void {
        @unlink($base);
        @unlink($path);
    });

    return $path;
}

function tlImport(string $path, string $fileName = 'theralink_leads_2026-11-15.xlsx', ?int $actorId = null): TherapistLeadImportResultData
{
    return app(ImportTherapistLeadsAction::class)->execute(new TherapistLeadImportData($path, $fileName, $actorId));
}

function tlPreview(string $path, string $fileName = 'theralink_leads_2026-11-15.xlsx'): TherapistLeadImportPreviewData
{
    return app(TherapistLeadImportService::class)->preview($path, $fileName);
}

it('imports only the New leads sheet with not contacted status and the file batch', function (): void {
    $admin = User::factory()->admin()->create();
    $path = tlWorkbook([
        tlRow(['ID' => '7', 'Name' => 'Cedar Physio', 'Phone' => '70 111 222', 'Followers' => '1,234', 'Status' => 'Interested']),
        tlRow(['ID' => '8', 'Name' => 'Solo Therapist', 'Type' => 'independent', 'Phone' => '+96171222333', 'Source' => 'instagram search', 'Found' => '15/11/2026', 'Followers' => '1.2k']),
    ]);

    $result = tlImport($path, 'theralink_leads_2026-11-15.xlsx', (int) $admin->id);

    expect($result->created)->toBe(2)
        ->and($result->batch)->toBe('2026-11-15')
        ->and(TherapistLead::query()->count())->toBe(2)
        ->and(TherapistLead::query()->where('name', 'Summary Person')->exists())->toBeFalse()
        ->and(TherapistLead::query()->where('name', 'Rejected Person')->exists())->toBeFalse();

    $cedar = TherapistLead::query()->where('name', 'Cedar Physio')->firstOrFail();
    expect($cedar->status)->toBe(TherapistLeadStatus::NotContacted)
        ->and($cedar->last_contacted_at)->toBeNull()
        ->and($cedar->phone)->toBe('+96170111222')
        ->and($cedar->phone_digits)->toBe('96170111222')
        ->and($cedar->type)->toBe(TherapistLeadType::Clinic)
        ->and($cedar->source)->toBe(TherapistLeadSource::GoogleMaps)
        ->and($cedar->followers)->toBe(1234)
        ->and($cedar->found_at?->toDateString())->toBe('2026-11-10')
        ->and($cedar->external_id)->toBe('7')
        ->and($cedar->import_batch)->toBe('2026-11-15')
        ->and($cedar->notes)->toBe('From the weekly file');

    $solo = TherapistLead::query()->where('name', 'Solo Therapist')->firstOrFail();
    expect($solo->type)->toBe(TherapistLeadType::Independent)
        ->and($solo->source)->toBe(TherapistLeadSource::InstagramSearch)
        ->and($solo->found_at?->toDateString())->toBe('2026-11-15')
        ->and($solo->followers)->toBe(1200);

    $log = AuditLog::query()->where('action', 'therapist_leads.imported')->sole();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->entity_type)->toBe('therapist_leads')
        ->and($log->entity_id)->toBeNull()
        ->and($log->new_values['file'])->toBe('theralink_leads_2026-11-15.xlsx')
        ->and($log->new_values['batch'])->toBe('2026-11-15')
        ->and($log->new_values['counts']['created'])->toBe(2);
});

it('reads hyperlink targets for Instagram and website cells and saves an Instagram-only lead', function (): void {
    $path = tlWorkbook([
        tlRow([
            'Name' => 'Insta Physio',
            'Phone' => null,
            'Instagram' => ['link' => 'https://www.instagram.com/Insta.Physio/?hl=en', 'text' => 'Open profile'],
            'Website' => ['link' => 'https://insta-physio.example', 'text' => 'Website'],
            'City' => null,
            'Region' => 'Instagram',
        ]),
    ]);

    tlImport($path);

    $lead = TherapistLead::query()->sole();
    expect($lead->phone)->toBeNull()
        ->and($lead->phone_digits)->toBeNull()
        ->and($lead->instagram_handle)->toBe('insta.physio')
        ->and($lead->website)->toBe('https://insta-physio.example')
        ->and($lead->region)->toBeNull();
});

it('uses the WhatsApp link as the phone when the phone cell is empty', function (): void {
    $path = tlWorkbook([
        tlRow(['Phone' => null, 'WhatsApp' => ['link' => 'https://wa.me/96170555666', 'text' => 'Open chat']]),
    ]);

    tlImport($path);

    expect(TherapistLead::query()->sole()->phone)->toBe('+96170555666');
});

it('rejects a row with no phone and no Instagram and keeps the rest', function (): void {
    $path = tlWorkbook([
        tlRow(['Name' => 'No Contact', 'Phone' => null]),
        tlRow(['Name' => 'Bad Phone', 'Phone' => 'call reception']),
        tlRow(['Name' => null, 'Phone' => '+96170333444']),
        tlRow(['Name' => 'Good', 'Phone' => '+96170444555']),
    ]);

    $preview = tlPreview($path);
    $reasons = array_map(static fn ($row): array => [$row->rowNumber, $row->invalidReason], $preview->invalid);

    expect($reasons)->toBe([
        [2, TherapistLeadRowNormalizer::REASON_NO_CONTACT],
        [3, TherapistLeadRowNormalizer::REASON_PHONE_INVALID],
        [4, TherapistLeadRowNormalizer::REASON_NAME_MISSING],
    ]);

    $result = tlImport($path);

    expect($result->created)->toBe(1)
        ->and($result->invalid)->toBe(3)
        ->and(TherapistLead::query()->pluck('name')->all())->toBe(['Good']);
});

it('imports with Instagram only and a warning when the phone is not valid', function (): void {
    $path = tlWorkbook([tlRow(['Phone' => '12', 'Instagram' => '@ValidHandle'])]);

    $preview = tlPreview($path);

    expect($preview->new)->toHaveCount(1)
        ->and($preview->new[0]->phone)->toBeNull()
        ->and($preview->new[0]->instagramHandle)->toBe('validhandle')
        ->and($preview->new[0]->warnings)->toBe([TherapistLeadRowNormalizer::WARNING_PHONE_DROPPED]);
});

it('skips duplicates of existing leads by phone and Instagram, fills only their empty fields and never touches status, notes or follow-up', function (): void {
    $contactedAt = now()->subDays(3)->startOfSecond();
    $byPhone = TherapistLead::query()->create([
        'name' => 'Existing Phone Lead',
        'phone' => '+96170111222',
        'phone_digits' => '96170111222',
        'status' => TherapistLeadStatus::Interested->value,
        'notes' => 'Keep these notes',
        'follow_up_date' => '2026-12-01',
        'last_contacted_at' => $contactedAt,
        'city' => 'Jounieh',
    ]);
    $byInstagram = TherapistLead::query()->create([
        'name' => 'Existing Insta Lead',
        'instagram_handle' => 'known.clinic',
        'status' => TherapistLeadStatus::Contacted->value,
        'notes' => 'Insta notes',
    ]);

    $path = tlWorkbook([
        tlRow(['Name' => 'Renamed In File', 'Phone' => '+961 70 111 222', 'City' => 'Beirut', 'Region' => 'Metn', 'Website' => 'https://phone-lead.example', 'Followers' => '900', 'Notes' => 'File notes']),
        tlRow(['Name' => 'Insta Again', 'Phone' => '+96171999888', 'Instagram' => 'https://instagram.com/Known.Clinic']),
    ]);

    $preview = tlPreview($path);
    expect(array_map(static fn (TherapistLeadImportDuplicateData $d): string => $d->reason, $preview->duplicates))->toBe([
        TherapistLeadImportDuplicateData::REASON_PHONE,
        TherapistLeadImportDuplicateData::REASON_INSTAGRAM,
    ])->and($preview->new)->toBe([]);

    $result = tlImport($path);

    expect($result->created)->toBe(0)
        ->and($result->skippedDuplicates)->toBe(2)
        ->and($result->filled)->toBe(2)
        ->and(TherapistLead::query()->count())->toBe(2);

    $byPhone->refresh();
    expect($byPhone->name)->toBe('Existing Phone Lead')
        ->and($byPhone->status)->toBe(TherapistLeadStatus::Interested)
        ->and($byPhone->notes)->toBe('Keep these notes')
        ->and($byPhone->follow_up_date?->toDateString())->toBe('2026-12-01')
        ->and($byPhone->last_contacted_at?->toDateTimeString())->toBe($contactedAt->toDateTimeString())
        ->and($byPhone->city)->toBe('Jounieh')
        ->and($byPhone->region)->toBe('Metn')
        ->and($byPhone->website)->toBe('https://phone-lead.example')
        ->and($byPhone->followers)->toBe(900)
        ->and($byPhone->import_batch)->toBeNull();

    $byInstagram->refresh();
    expect($byInstagram->status)->toBe(TherapistLeadStatus::Contacted)
        ->and($byInstagram->notes)->toBe('Insta notes')
        ->and($byInstagram->phone)->toBe('+96171999888')
        ->and($byInstagram->phone_digits)->toBe('96171999888');
});

it('does not treat a matching external ID alone as a duplicate', function (): void {
    TherapistLead::query()->create([
        'name' => 'Last Week',
        'phone' => '+96170000111',
        'phone_digits' => '96170000111',
        'status' => TherapistLeadStatus::NotContacted->value,
        'external_id' => '1',
        'import_batch' => '2026-11-08',
    ]);

    $result = tlImport(tlWorkbook([tlRow(['ID' => '1', 'Name' => 'This Week', 'Phone' => '+96170000222'])]));

    expect($result->created)->toBe(1)
        ->and(TherapistLead::query()->where('external_id', '1')->count())->toBe(2);
});

it('skips rows that repeat an earlier row of the same file', function (): void {
    $path = tlWorkbook([
        tlRow(['Name' => 'First', 'Phone' => '+96170123123', 'Instagram' => 'first_handle']),
        tlRow(['Name' => 'Same Phone', 'Phone' => '70 123 123']),
        tlRow(['Name' => 'Same Insta', 'Phone' => null, 'Instagram' => '@First_Handle']),
    ]);

    $preview = tlPreview($path);

    expect(array_map(static fn (TherapistLeadImportDuplicateData $d): string => $d->reason, $preview->duplicates))->toBe([
        'Duplicate of row 2 in this file',
        'Duplicate of row 2 in this file',
    ]);

    $result = tlImport($path);

    expect($result->created)->toBe(1)
        ->and(TherapistLead::query()->pluck('name')->all())->toBe(['First']);
});

it('puts rows of existing therapist accounts in their own group and writes nothing for them', function (): void {
    User::factory()->therapist()->create(['phone' => '+96176543210']);
    $path = tlWorkbook([
        tlRow(['Name' => 'Already Ours', 'Phone' => '76 543 210']),
        tlRow(['Name' => 'New Person', 'Phone' => '+96176000999']),
    ]);

    $preview = tlPreview($path);

    expect(array_map(static fn ($row): string => (string) $row->name, $preview->alreadyTherapist))->toBe(['Already Ours'])
        ->and($preview->counts())->toMatchArray(['new' => 1, 'already_therapist' => 1]);

    $queries = 0;
    DB::listen(static function () use (&$queries): void {
        $queries++;
    });
    $result = tlImport($path);

    expect($result->skippedAlreadyTherapist)->toBe(1)
        ->and($result->created)->toBe(1)
        ->and(TherapistLead::query()->where('name', 'Already Ours')->exists())->toBeFalse()
        ->and($queries)->toBeLessThan(15);
});

/* ── Email column ───────────────────────────────────────────────── */

it('reads an optional Email column, takes the address from a mailto link and saves an email-only lead', function (): void {
    $headers = [...TL_HEADERS, 'Email'];
    $path = tlWorkbook([
        tlRow(['Name' => 'Mail Only', 'Phone' => null, 'Email' => '  Desk@Mail-Only.Example ']),
        tlRow(['Name' => 'Mail Link', 'Phone' => '+96170200300', 'Email' => ['link' => 'mailto:Front@Linked.Example?subject=Hello', 'text' => 'Send email']]),
    ], $headers);

    $result = tlImport($path);

    expect($result->created)->toBe(2)
        ->and(TherapistLead::query()->where('name', 'Mail Only')->sole()->email)->toBe('desk@mail-only.example')
        ->and(TherapistLead::query()->where('name', 'Mail Only')->sole()->phone)->toBeNull()
        ->and(TherapistLead::query()->where('name', 'Mail Link')->sole()->email)->toBe('front@linked.example');
});

it('still imports a file without an Email column', function (): void {
    $path = tlWorkbook([tlRow(['Name' => 'No Email Column', 'Phone' => '+96170200400'])]);

    $result = tlImport($path);

    expect($result->created)->toBe(1)
        ->and(TherapistLead::query()->sole()->email)->toBeNull();
});

it('skips rows whose email is already a lead or repeats an earlier row, ignoring case, and fills a free email', function (): void {
    $existing = TherapistLead::query()->create(['name' => 'Known Mail', 'email' => 'known@mail.example', 'status' => TherapistLeadStatus::Contacted->value]);
    $phoneLead = TherapistLead::query()->create(['name' => 'Phone Lead', 'phone' => '+96170200500', 'phone_digits' => '96170200500', 'status' => TherapistLeadStatus::NotContacted->value]);

    $path = tlWorkbook([
        tlRow(['Name' => 'Known Again', 'Phone' => null, 'Email' => 'KNOWN@Mail.Example']),
        tlRow(['Name' => 'First Mail', 'Phone' => null, 'Email' => 'first@mail.example']),
        tlRow(['Name' => 'Same Mail', 'Phone' => '+96170200600', 'Email' => 'First@Mail.Example']),
        tlRow(['Name' => 'Phone Lead Again', 'Phone' => '+96170200500', 'Email' => 'phone.lead@mail.example']),
    ], [...TL_HEADERS, 'Email']);

    $preview = tlPreview($path);

    expect(array_map(static fn (TherapistLeadImportDuplicateData $d): string => $d->reason, $preview->duplicates))->toBe([
        TherapistLeadImportDuplicateData::REASON_EMAIL,
        'Duplicate of row 3 in this file',
        TherapistLeadImportDuplicateData::REASON_PHONE,
    ])->and($preview->duplicates[0]->existingLeadId)->toBe($existing->id)
        ->and(array_map(static fn ($row): string => (string) $row->name, $preview->new))->toBe(['First Mail']);

    $result = tlImport($path);

    expect($result->created)->toBe(1)
        ->and($result->skippedDuplicates)->toBe(3)
        ->and(TherapistLead::query()->count())->toBe(3)
        ->and($existing->refresh()->status)->toBe(TherapistLeadStatus::Contacted)
        ->and($phoneLead->refresh()->email)->toBe('phone.lead@mail.example');
});

it('puts a row whose email belongs to a therapist account in Already a therapist', function (): void {
    User::factory()->therapist()->create(['email' => 'Therapist@Mail.Example', 'phone' => '+96176111222']);
    $path = tlWorkbook([
        tlRow(['Name' => 'Therapist By Email', 'Phone' => '+96170200700', 'Email' => 'therapist@mail.example']),
        tlRow(['Name' => 'Someone Else', 'Phone' => '+96170200800', 'Email' => 'someone@mail.example']),
    ], [...TL_HEADERS, 'Email']);

    $preview = tlPreview($path);

    expect(array_map(static fn ($row): string => (string) $row->name, $preview->alreadyTherapist))->toBe(['Therapist By Email'])
        ->and(array_map(static fn ($row): string => (string) $row->name, $preview->new))->toBe(['Someone Else']);

    tlImport($path);

    expect(TherapistLead::query()->pluck('name')->all())->toBe(['Someone Else']);
});

it('drops an invalid email with a warning when another contact is present and rejects it as the only contact', function (): void {
    $path = tlWorkbook([
        tlRow(['Name' => 'Bad Mail With Phone', 'Phone' => '+96170200900', 'Email' => 'not-an-email']),
        tlRow(['Name' => 'Bad Mail Only', 'Phone' => null, 'Email' => 'still@not@valid']),
        tlRow(['Name' => 'Nothing At All', 'Phone' => null, 'Email' => null]),
    ], [...TL_HEADERS, 'Email']);

    $preview = tlPreview($path);

    expect($preview->new)->toHaveCount(1)
        ->and($preview->new[0]->email)->toBeNull()
        ->and($preview->new[0]->warnings)->toBe(['Email address is not valid and was left out'])
        ->and(array_map(static fn ($row): array => [$row->name, $row->invalidReason], $preview->invalid))->toBe([
            ['Bad Mail Only', 'Email address is not valid'],
            ['Nothing At All', 'No phone number, Instagram handle or email'],
        ]);
});

it('refuses a sheet that lacks required headers and names them', function (): void {
    $path = tlWorkbook([tlRow()], ['Name', 'City', 'Region']);

    expect(fn () => tlPreview($path))->toThrow(
        TherapistLeadImportException::class,
        'The "New leads" sheet is missing these columns: Phone, Instagram.',
    );
});

it('matches headers ignoring case and spaces', function (): void {
    $path = tlWorkbook(
        [['  NAME ' => 'Case Insensitive', ' phone' => '+96170777888', 'INSTAGRAM' => null]],
        ['  NAME ', ' phone', 'INSTAGRAM'],
    );

    expect(tlImport($path)->created)->toBe(1);
});

it('reads the one lead sheet of a workbook without a New leads sheet and never the Summary or Rejected sheets', function (): void {
    $path = tlWorkbook([tlRow(['Name' => 'From Leads Sheet', 'Phone' => '+96170300100'])], null, 'Leads');

    $result = tlImport($path);

    expect($result->created)->toBe(1)
        ->and(TherapistLead::query()->pluck('name')->all())->toBe(['From Leads Sheet']);
});

it('refuses a workbook whose only sheets are Summary and Rejected by model', function (): void {
    $path = tlSheetsWorkbook([
        'Summary' => [['Name', 'Phone', 'Instagram'], [['Name' => 'Summary Person', 'Phone' => '+96170999001']]],
        'rejected by MODEL' => [['Name', 'Phone', 'Instagram'], [['Name' => 'Rejected Person', 'Phone' => '+96170999002']]],
    ]);

    expect(fn () => tlPreview($path))->toThrow(TherapistLeadImportException::class, 'The workbook has no "New leads" sheet and no other sheet with lead columns');
});

it('refuses a workbook whose other sheets have no contact column', function (): void {
    $path = tlSingleSheetWorkbook('Leads', ['Name', 'City'], [['Name' => 'No Contact Column', 'City' => 'Beirut']]);

    expect(fn () => tlPreview($path))->toThrow(TherapistLeadImportException::class, 'The workbook has no "New leads" sheet and no other sheet with lead columns');
});

it('refuses a workbook with two lead sheets and no New leads sheet', function (): void {
    $path = tlSheetsWorkbook([
        'Leads' => [['Name', 'Instagram'], [['Name' => 'One', 'Instagram' => 'one_handle']]],
        'Physiotherapy' => [['#', 'Name', 'Address', 'Phone / Fax'], [['#' => '1', 'Name' => 'Two', 'Address' => 'ZAHLE', 'Phone / Fax' => '71/923523']]],
    ]);

    expect(fn () => tlPreview($path))->toThrow(TherapistLeadImportException::class, 'The workbook has several sheets with lead columns (Leads, Physiotherapy).');
});

it('reads only the New leads sheet when another lead sheet is also present', function (): void {
    $path = tlSheetsWorkbook([
        'Leads' => [TL_HEADERS, [tlRow(['Name' => 'Other Sheet', 'Phone' => '+96170300200'])]],
        'New leads' => [TL_HEADERS, [tlRow(['Name' => 'Weekly Sheet', 'Phone' => '+96170300300'])]],
    ]);

    expect(tlImport($path)->created)->toBe(1)
        ->and(TherapistLead::query()->pluck('name')->all())->toBe(['Weekly Sheet']);
});

it('keeps the strict header check on the New leads sheet', function (): void {
    $path = tlSheetsWorkbook([
        'New leads' => [['Name', 'WhatsApp'], [['Name' => 'Weekly', 'WhatsApp' => 'https://wa.me/96170300400']]],
    ]);

    expect(fn () => tlPreview($path))->toThrow(TherapistLeadImportException::class, 'The "New leads" sheet is missing these columns: Phone, Instagram.');
});

it('names the fallback sheet when it has no rows', function (): void {
    $path = tlSingleSheetWorkbook('Leads', ['Name', 'Phone'], []);

    expect(fn () => tlPreview($path))->toThrow(TherapistLeadImportException::class, 'The "Leads" sheet has no leads to import.');
});

it('refuses a file with more rows than allowed and writes nothing', function (): void {
    config(['therapist_leads.import.max_rows' => 2]);
    $path = tlWorkbook([
        tlRow(['Phone' => '+96170000001']),
        tlRow(['Phone' => '+96170000002']),
        tlRow(['Phone' => '+96170000003']),
    ]);

    expect(fn () => tlImport($path))->toThrow(TherapistLeadImportException::class, 'The file has more than 2 leads.');
    expect(TherapistLead::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'therapist_leads.imported')->count())->toBe(0);
});

it('refuses a file that is not an xlsx workbook', function (): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'leads');
    file_put_contents($path, 'name,phone');
    register_shutdown_function(static fn () => @unlink($path));

    expect(fn () => tlPreview($path))->toThrow(TherapistLeadImportException::class, 'The file could not be read.');
});

it('refuses a file larger than the configured size', function (): void {
    config(['therapist_leads.import.max_file_kb' => 1]);
    $path = tlWorkbook(array_map(static fn (int $i): array => tlRow(['Phone' => '+9617000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'Notes' => str_repeat('x', 400).$i]), range(1, 20)));

    expect(fn () => tlPreview($path))->toThrow(TherapistLeadImportException::class, 'The file is larger than 1 KB.');
});

it('ignores fully empty rows and cuts long cells', function (): void {
    config(['therapist_leads.import.cell_max_length' => 40]);
    $path = tlWorkbook([
        tlRow(['Name' => 'Row One', 'Phone' => '+96170100100', 'Notes' => str_repeat('n', 100)]),
        array_fill_keys(TL_HEADERS, null),
        tlRow(['Name' => 'Row Three', 'Phone' => '+96170100101']),
    ]);

    $preview = tlPreview($path);

    expect($preview->totalRows())->toBe(2)
        ->and(mb_strlen((string) $preview->new[0]->notes))->toBe(40)
        ->and($preview->new[1]->rowNumber)->toBe(4);
});

it('derives the batch from the file name', function (string $fileName, string $batch): void {
    expect(TherapistLeadImportBatch::fromFileName($fileName))->toBe($batch);
})->with([
    ['theralink_leads_2026-11-15.xlsx', '2026-11-15'],
    ['theralink_leads_2026-11-15 (1).xlsx', '2026-11-15'],
    ['My Leads: week 3.xlsx', 'My-Leads-week-3'],
    [str_repeat('a', 90).'.xlsx', str_repeat('a', 64)],
]);

it('parses Instagram handles from the shapes the file uses', function (?string $input, ?string $expected): void {
    expect(TherapistLeadInstagramHandle::normalize($input))->toBe($expected);
})->with([
    ['@Some.Clinic', 'some.clinic'],
    ['some_clinic', 'some_clinic'],
    ['instagram.com/some_clinic', 'some_clinic'],
    ['https://www.instagram.com/Some.Clinic/?hl=en', 'some.clinic'],
    ['https://www.instagram.com/p/AbC123/', null],
    ['https://www.instagram.com/reel/AbC123/', null],
    ['https://example.com/some_clinic', null],
    ['has space', null],
    ['', null],
]);

it('parses followers and found dates', function (): void {
    $normalizer = app(TherapistLeadRowNormalizer::class);

    expect($normalizer->followers('1,234'))->toBe(1234)
        ->and($normalizer->followers('1.2k'))->toBe(1200)
        ->and($normalizer->followers('3M'))->toBe(3000000)
        ->and($normalizer->followers('many'))->toBeNull()
        ->and($normalizer->foundDate('46341'))->toBe('2026-11-15')
        ->and($normalizer->foundDate('2026-11-15'))->toBe('2026-11-15')
        ->and($normalizer->foundDate('5/11/2026'))->toBe('2026-11-05')
        ->and($normalizer->foundDate('yesterday'))->toBeNull();
});

/* ── Merged and directory layouts ───────────────────────────────── */

const TL_MERGED_HEADERS = ['Name', 'Type', 'City', 'Region', 'Phone', 'WhatsApp', 'Instagram', 'Website', 'Source', 'Found', 'Followers', 'Status', 'Notes', 'Scout ID'];

const TL_DIRECTORY_HEADERS = ['#', 'Name', 'Address', 'Phone / Fax'];

/**
 * @return list<array<string, mixed>>
 */
function tlMergedRows(): array
{
    return [
        [
            'Name' => 'Hashtag Physio', 'Type' => 'Clinic', 'City' => 'Achrafieh', 'Region' => 'Instagram',
            'WhatsApp' => ['link' => 'https://wa.me/96170400100', 'text' => 'Open chat'],
            'Instagram' => 'https://www.instagram.com/hashtag.physio/', 'Source' => 'Instagram hashtag',
            'Found' => '2026-11-01', 'Followers' => '2.5k', 'Status' => 'Unchecked', 'Notes' => 'Merged note', 'Scout ID' => 'S-17',
        ],
        [
            'Name' => 'Profile Physio', 'Type' => 'Independent', 'City' => 'Zahle', 'Phone' => '+961 71 400 200',
            'Instagram' => '@profile_physio', 'Source' => 'Instagram', 'Status' => 'Unchecked', 'Scout ID' => 'S-18',
        ],
        [
            'Name' => 'Chat Only Physio', 'Region' => 'Instagram', 'WhatsApp' => 'https://wa.me/96176400300',
            'Instagram' => 'chat_only_physio', 'Source' => 'Instagram', 'Status' => 'Unchecked', 'Scout ID' => 'S-19',
        ],
    ];
}

it('imports the merged single-sheet layout with Scout ID, reordered columns and the new sources', function (): void {
    $path = tlSingleSheetWorkbook('Leads', TL_MERGED_HEADERS, tlMergedRows());

    $preview = tlPreview($path);

    expect($preview->invalid)->toBe([])
        ->and($preview->duplicates)->toBe([])
        ->and(array_map(static fn ($row): array => $row->warnings, $preview->new))->toBe([[], [], []]);

    expect(tlImport($path)->created)->toBe(3);

    $hashtag = TherapistLead::query()->where('name', 'Hashtag Physio')->sole();
    expect($hashtag->phone)->toBe('+96170400100')
        ->and($hashtag->instagram_handle)->toBe('hashtag.physio')
        ->and($hashtag->source)->toBe(TherapistLeadSource::InstagramHashtag)
        ->and($hashtag->type)->toBe(TherapistLeadType::Clinic)
        ->and($hashtag->city)->toBe('Achrafieh')
        ->and($hashtag->region)->toBe('Beirut')
        ->and($hashtag->status)->toBe(TherapistLeadStatus::NotContacted)
        ->and($hashtag->external_id)->toBe('S-17')
        ->and($hashtag->followers)->toBe(2500)
        ->and($hashtag->found_at?->toDateString())->toBe('2026-11-01')
        ->and($hashtag->notes)->toBe('Merged note');

    $profile = TherapistLead::query()->where('name', 'Profile Physio')->sole();
    expect($profile->source)->toBe(TherapistLeadSource::Instagram)
        ->and($profile->phone)->toBe('+96171400200')
        ->and($profile->region)->toBe('Bekaa')
        ->and($profile->external_id)->toBe('S-18');

    $chatOnly = TherapistLead::query()->where('name', 'Chat Only Physio')->sole();
    expect($chatOnly->phone)->toBe('+96176400300')
        ->and($chatOnly->city)->toBeNull()
        ->and($chatOnly->region)->toBeNull();
});

it('re-imports the merged layout over existing leads without creating anything', function (): void {
    TherapistLead::query()->create([
        'name' => 'Known Before',
        'phone' => '+96171400200',
        'phone_digits' => '96171400200',
        'status' => TherapistLeadStatus::Contacted->value,
    ]);
    $path = tlSingleSheetWorkbook('Leads', TL_MERGED_HEADERS, tlMergedRows());

    $first = tlImport($path);
    $second = tlImport($path);

    expect($first->created)->toBe(2)
        ->and($first->skippedDuplicates)->toBe(1)
        ->and($second->created)->toBe(0)
        ->and($second->skippedDuplicates)->toBe(3)
        ->and($second->invalid)->toBe(0)
        ->and(TherapistLead::query()->count())->toBe(3);
});

it('imports the directory layout with city, region, notes, Directory source and the primary phone', function (): void {
    $path = tlSingleSheetWorkbook('Physiotherapy', TL_DIRECTORY_HEADERS, [
        ['#' => '1', 'Name' => 'BODY COACH S.A.L(MOF#3133866)', 'Address' => 'ACHRAFIEH - SASSINE - SYOUFI ST.', 'Phone / Fax' => '01/334872 - 03/731930 ; 81/818001 / Fax:01/334872'],
        ['#' => '2', 'Name' => 'CHADI JEAN HADDAD (MOF# 220569)', 'Address' => 'ZAHLE - HIGHWAY', 'Phone / Fax' => '01/560973 - 71/790286 ; 03/830413'],
        ['#' => '3', 'Name' => 'DR. MUNIR LAWAND (PHYSIO MOF# 3014891)', 'Address' => 'GHAZIYEH (EL) - MAIN ST', 'Phone / Fax' => '08/810030 - 03/823636 / Fax:08/810030'],
        ['#' => '4', 'Name' => 'CEDAR PHYSIO', 'Address' => 'ACHRAFIEH', 'Phone / Fax' => '76/454567'],
        ['#' => '5', 'Name' => 'CEDAR PHYSIO', 'Address' => 'JOUNIEH - MAIN ROAD', 'Phone / Fax' => '71/923523'],
        ['#' => '6', 'Name' => 'FAX ONLY CENTER', 'Address' => 'ZAHLE', 'Phone / Fax' => 'Fax:08/810031'],
        ['#' => '7', 'Name' => 'SPLIT NUMBERS', 'Address' => 'ZAHLE', 'Phone / Fax' => '01374700 - 03512171'],
    ]);

    $preview = tlPreview($path);

    expect($preview->invalid)->toBe([])
        ->and($preview->duplicates)->toBe([])
        ->and(array_map(static fn ($row): array => [$row->rowNumber, $row->warnings], array_values(array_filter($preview->new, static fn ($row): bool => $row->warnings !== []))))
        ->toBe([[7, [TherapistLeadRowNormalizer::WARNING_FAX_USED]]]);

    expect(tlImport($path)->created)->toBe(7)
        ->and(TherapistLead::query()->where('name', 'CEDAR PHYSIO')->count())->toBe(2);

    $bodyCoach = TherapistLead::query()->where('name', 'BODY COACH S.A.L')->sole();
    expect($bodyCoach->phone)->toBe('+9613731930')
        ->and($bodyCoach->city)->toBe('Achrafieh')
        ->and($bodyCoach->region)->toBe('Beirut')
        ->and($bodyCoach->source)->toBe(TherapistLeadSource::Directory)
        ->and($bodyCoach->type)->toBeNull()
        ->and($bodyCoach->external_id)->toBeNull()
        ->and($bodyCoach->notes)->toBe(implode("\n", [
            'Address: ACHRAFIEH - SASSINE - SYOUFI ST.',
            'Registration: MOF# 3133866',
            'Other numbers: +9611334872, +96181818001',
            'Fax: +9611334872',
        ]));

    $chadi = TherapistLead::query()->where('name', 'CHADI JEAN HADDAD')->sole();
    expect($chadi->phone)->toBe('+96171790286')
        ->and($chadi->city)->toBe('Zahle')
        ->and($chadi->region)->toBe('Bekaa')
        ->and($chadi->notes)->toBe("Address: ZAHLE - HIGHWAY\nRegistration: MOF# 220569\nOther numbers: +9611560973, +9613830413");

    $munir = TherapistLead::query()->where('name', 'DR. MUNIR LAWAND')->sole();
    expect($munir->phone)->toBe('+9613823636')
        ->and($munir->city)->toBe('Ghaziyeh (El)')
        ->and($munir->region)->toBe('South')
        ->and($munir->notes)->toBe("Address: GHAZIYEH (EL) - MAIN ST\nRegistration: MOF# 3014891\nOther numbers: +9618810030\nFax: +9618810030");

    $faxOnly = TherapistLead::query()->where('name', 'FAX ONLY CENTER')->sole();
    expect($faxOnly->phone)->toBe('+9618810031')
        ->and($faxOnly->notes)->toBe('Address: ZAHLE');

    expect(TherapistLead::query()->where('name', 'SPLIT NUMBERS')->sole()->phone)->toBe('+9613512171');
});

it('splits a phone cell into primary, other and fax numbers', function (string $cell, ?string $primary, array $others, array $fax, bool $faxUsed): void {
    $list = app(TherapistLeadPhoneList::class)->parse($cell);

    expect([$list->primary, $list->others, $list->fax, $list->faxUsedAsPrimary])->toBe([$primary, $others, $fax, $faxUsed]);
})->with([
    'single mobile' => ['76/454567', '+96176454567', [], [], false],
    'landline first' => ['01/560973 - 71/790286 ; 03/830413', '+96171790286', ['+9611560973', '+9613830413'], [], false],
    'fax after slash' => ['01/334872 - 03/731930 ; 81/818001 / Fax:01/334872', '+9613731930', ['+9611334872', '+96181818001'], ['+9611334872'], false],
    'no slashes' => ['01374700 - 03512171', '+9613512171', ['+9611374700'], [], false],
    'single 71' => ['71/923523', '+96171923523', [], [], false],
    'fax repeats landline' => ['08/810030 - 03/823636 / Fax:08/810030', '+9613823636', ['+9618810030'], ['+9618810030'], false],
    'fax only' => ['Fax: 01/334872', '+9611334872', [], [], true],
    'landlines only' => ['01/560973 ; 04/123456', '+9611560973', ['+9614123456'], [], false],
    'weekly format' => ['+961 70 111 222', '+96170111222', [], [], false],
    'not a number' => ['12', null, [], [], false],
]);

it('moves a MOF registration from the name to the notes', function (string $name, string $expectedName, ?string $expectedNotes): void {
    $row = app(TherapistLeadRowNormalizer::class)->normalize(
        new TherapistLeadImportRawRowData(2, ['name' => $name, 'phone' => '71/923523']),
    );

    expect($row->name)->toBe($expectedName)
        ->and($row->notes)->toBe($expectedNotes)
        ->and($row->isValid())->toBeTrue();
})->with([
    'no space before bracket' => ['BODY COACH S.A.L(MOF#3133866)', 'BODY COACH S.A.L', 'Registration: MOF# 3133866'],
    'space after hash' => ['CHADI JEAN HADDAD (MOF# 220569)', 'CHADI JEAN HADDAD', 'Registration: MOF# 220569'],
    'word before MOF' => ['DR. MUNIR LAWAND (PHYSIO MOF# 3014891)', 'DR. MUNIR LAWAND', 'Registration: MOF# 3014891'],
    'nothing else in the name' => ['(MOF# 1)', '(MOF# 1)', null],
    'no registration' => ['Plain Clinic (Main Branch)', 'Plain Clinic (Main Branch)', null],
]);
