<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\PublicIntake\TherapistLeads\Actions\ImportTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportDuplicateData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\TherapistLeadImportException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Services\ITherapistLeadImportService;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadImportBatch;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadRowNormalizer;
use App\Domains\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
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

    foreach ($headers as $index => $header) {
        $leads->setCellValue([$index + 1, 1], $header);
    }

    foreach ($rows as $offset => $row) {
        foreach ($headers as $index => $header) {
            $value = $row[$header] ?? null;
            $coordinate = [$index + 1, $offset + 2];

            if (is_array($value)) {
                $leads->setCellValueExplicit($coordinate, $value['text'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $leads->getCell($coordinate)->getHyperlink()->setUrl($value['link']);
            } elseif ($value !== null) {
                $leads->setCellValueExplicit($coordinate, (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        }
    }

    $rejected = $book->createSheet();
    $rejected->setTitle('Rejected by model');
    $rejected->fromArray([['Name', 'Phone', 'Instagram'], ['Rejected Person', '+96170999002', 'rejected_person']]);

    $base = (string) tempnam(sys_get_temp_dir(), 'leads');
    $path = $base.'.xlsx';
    (new Xlsx($book))->save($path);
    register_shutdown_function(static function () use ($base, $path): void {
        @unlink($base);
        @unlink($path);
    });

    return $path;
}

function tlImport(string $path, string $fileName = 'theralink_leads_2026-11-15.xlsx', ?int $actorId = null): \App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportResultData
{
    return app(ImportTherapistLeadsAction::class)->execute(new TherapistLeadImportData($path, $fileName, $actorId));
}

function tlPreview(string $path, string $fileName = 'theralink_leads_2026-11-15.xlsx'): \App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportPreviewData
{
    return app(ITherapistLeadImportService::class)->preview($path, $fileName);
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

it('refuses a workbook without the New leads sheet', function (): void {
    $path = tlWorkbook([tlRow()], null, 'Leads');

    expect(fn () => tlPreview($path))->toThrow(TherapistLeadImportException::class, 'The workbook has no sheet named "New leads".');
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
    expect(\App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadInstagramHandle::normalize($input))->toBe($expected);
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
