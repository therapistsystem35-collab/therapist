<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\PublicIntake\TherapistLeads\Actions\BulkDeleteTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\BulkUpdateTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\DeleteTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\ExportTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadFollowUpAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadStatusAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadBulkActionData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadBulkUpdateData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $attributes
 */
function tbLead(string $name, array $attributes = []): TherapistLead
{
    static $sequence = 0;
    $sequence++;
    $digits = '9617'.str_pad((string) $sequence, 7, '0', STR_PAD_LEFT);

    return TherapistLead::query()->create(array_merge([
        'name' => $name,
        'phone' => '+'.$digits,
        'phone_digits' => $digits,
        'status' => TherapistLeadStatus::NotContacted->value,
    ], $attributes));
}

it('bulk updates status, stamps last contacted only where the status changed, and logs it', function (): void {
    $admin = User::factory()->admin()->create();
    $earlier = now()->subDays(5)->startOfSecond();
    $a = tbLead('A');
    $b = tbLead('B', ['status' => TherapistLeadStatus::Contacted->value, 'last_contacted_at' => $earlier]);

    $count = app(BulkUpdateTherapistLeadsAction::class)->execute(TherapistLeadBulkUpdateData::make(
        [$a->id, (string) $b->id, 999999, -1],
        TherapistLeadStatus::Contacted,
        true,
        '2026-12-20',
        (int) $admin->id,
    ));

    expect($count)->toBe(2)
        ->and($a->refresh()->status)->toBe(TherapistLeadStatus::Contacted)
        ->and($a->last_contacted_at)->not->toBeNull()
        ->and($a->follow_up_date?->toDateString())->toBe('2026-12-20')
        ->and($b->refresh()->last_contacted_at?->toDateTimeString())->toBe($earlier->toDateTimeString())
        ->and($b->follow_up_date?->toDateString())->toBe('2026-12-20');

    $log = AuditLog::query()->where('action', 'therapist_leads.bulk_updated')->sole();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->entity_type)->toBe('therapist_leads')
        ->and($log->new_values)->toMatchArray([
            'ids' => [(int) $a->id, (int) $b->id],
            'count' => 2,
            'status' => 'contacted',
            'status_changed_count' => 1,
            'follow_up_date' => '2026-12-20',
        ]);
});

it('bulk clears the follow-up date without touching status', function (): void {
    $lead = tbLead('A', ['follow_up_date' => '2026-12-01', 'status' => TherapistLeadStatus::Interested->value]);

    app(BulkUpdateTherapistLeadsAction::class)->execute(TherapistLeadBulkUpdateData::make([$lead->id], null, true, '', null));

    expect($lead->refresh()->follow_up_date)->toBeNull()
        ->and($lead->status)->toBe(TherapistLeadStatus::Interested)
        ->and($lead->last_contacted_at)->toBeNull();
});

it('refuses an empty selection, an oversized selection and a bulk update with nothing to change', function (): void {
    config(['therapist_leads.bulk_max_ids' => 2]);
    $lead = tbLead('A');

    expect(fn () => app(BulkDeleteTherapistLeadsAction::class)->execute(TherapistLeadBulkActionData::fromIds([], null)))
        ->toThrow(InvalidTherapistLeadDataException::class, 'Select at least one lead.')
        ->and(fn () => app(BulkDeleteTherapistLeadsAction::class)->execute(TherapistLeadBulkActionData::fromIds([1, 2, 3], null)))
        ->toThrow(InvalidTherapistLeadDataException::class, 'Select at most 2 leads at a time.')
        ->and(fn () => app(BulkUpdateTherapistLeadsAction::class)->execute(TherapistLeadBulkUpdateData::make([$lead->id], null, false, null, null)))
        ->toThrow(InvalidTherapistLeadDataException::class, BulkUpdateTherapistLeadsAction::MESSAGE_NOTHING_TO_CHANGE)
        ->and(fn () => app(BulkUpdateTherapistLeadsAction::class)->execute(TherapistLeadBulkUpdateData::make([$lead->id], null, true, '31/12/2026', null)))
        ->toThrow(InvalidTherapistLeadDataException::class, 'Follow-up date must be a valid date.');
});

it('bulk deletes the selected leads and logs ids and count', function (): void {
    $admin = User::factory()->admin()->create();
    $a = tbLead('A');
    $b = tbLead('B');
    $keep = tbLead('Keep');

    $deleted = app(BulkDeleteTherapistLeadsAction::class)->execute(TherapistLeadBulkActionData::fromIds([$a->id, $b->id], (int) $admin->id));

    expect($deleted)->toBe(2)
        ->and(TherapistLead::query()->pluck('id')->all())->toBe([$keep->id]);

    $log = AuditLog::query()->where('action', 'therapist_leads.bulk_deleted')->sole();
    expect($log->new_values)->toBe(['ids' => [(int) $a->id, (int) $b->id], 'count' => 2])
        ->and($log->user_id)->toBe($admin->id);
});

it('exports the selected leads to xlsx with formula guarding and logs the export', function (): void {
    $admin = User::factory()->admin()->create();
    $a = tbLead('=HYPERLINK("http://evil")', ['instagram_handle' => 'clinic.a', 'email' => '=cmd@clinic.example', 'notes' => '+cmd']);
    tbLead('Not Selected');

    $binary = app(ExportTherapistLeadsAction::class)->execute(TherapistLeadBulkActionData::fromIds([$a->id], (int) $admin->id));

    expect($binary->fileName)->toEndWith('.xlsx')
        ->and($binary->mimeType)->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $base = (string) tempnam(sys_get_temp_dir(), 'export');
    $path = $base.'.xlsx';
    file_put_contents($path, $binary->contents);
    $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, false, false, false);
    @unlink($base);
    @unlink($path);

    expect($rows)->toHaveCount(2)
        ->and($rows[0][0])->toBe('Name')
        ->and($rows[1][0])->toBe('\'=HYPERLINK("http://evil")')
        ->and($rows[1][2])->toBe('clinic.a')
        ->and($rows[0][3])->toBe('Email')
        ->and($rows[1][3])->toBe('\'=cmd@clinic.example')
        ->and($rows[1][14])->toBe('\'+cmd');

    $log = AuditLog::query()->where('action', 'therapist_leads.exported')->sole();
    expect($log->new_values)->toMatchArray(['ids' => [(int) $a->id], 'count' => 1, 'format' => 'xlsx']);
});

it('deletes one lead and logs its old values', function (): void {
    $admin = User::factory()->admin()->create();
    $lead = tbLead('Gone Lead', ['instagram_handle' => 'gone.lead', 'status' => TherapistLeadStatus::Interested->value]);

    app(DeleteTherapistLeadAction::class)->execute((int) $lead->id, (int) $admin->id);

    expect(TherapistLead::query()->count())->toBe(0);

    $log = AuditLog::query()->where('action', 'therapist_leads.deleted')->sole();
    expect($log->entity_type)->toBe('therapist_leads')
        ->and($log->entity_id)->toBe($lead->id)
        ->and($log->user_id)->toBe($admin->id)
        ->and($log->old_values)->toBe([
            'name' => 'Gone Lead',
            'phone' => $lead->phone,
            'instagram_handle' => 'gone.lead',
            'email' => null,
            'status' => 'interested',
        ]);

    expect(fn () => app(DeleteTherapistLeadAction::class)->execute((int) $lead->id, null))->toThrow(ModelNotFoundException::class);
});

it('changes status inline and stamps last contacted only on a real change', function (): void {
    $lead = tbLead('Inline');
    $action = app(UpdateTherapistLeadStatusAction::class);

    $same = $action->execute((int) $lead->id, TherapistLeadStatus::NotContacted);
    expect($same->last_contacted_at)->toBeNull();

    $changed = $action->execute((int) $lead->id, TherapistLeadStatus::Interested);
    expect($changed->status)->toBe(TherapistLeadStatus::Interested)
        ->and($changed->last_contacted_at)->not->toBeNull()
        ->and(AuditLog::query()->count())->toBe(0);
});

it('changes and clears the follow-up date inline', function (): void {
    $lead = tbLead('Inline', ['status' => TherapistLeadStatus::Contacted->value]);
    $action = app(UpdateTherapistLeadFollowUpAction::class);

    expect($action->execute((int) $lead->id, '2026-12-24')->follow_up_date?->toDateString())->toBe('2026-12-24')
        ->and($action->execute((int) $lead->id, null)->follow_up_date)->toBeNull()
        ->and($lead->refresh()->last_contacted_at)->toBeNull()
        ->and(fn () => $action->execute((int) $lead->id, 'soon'))->toThrow(InvalidTherapistLeadDataException::class);
});
