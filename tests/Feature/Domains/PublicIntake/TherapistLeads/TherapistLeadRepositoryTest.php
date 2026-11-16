<?php

declare(strict_types=1);

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadContactMethod;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSortColumn;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactLinks;
use App\Domains\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $attributes
 */
function trLead(string $name, array $attributes = []): TherapistLead
{
    static $sequence = 0;
    $sequence++;
    $digits = '9617'.str_pad((string) $sequence, 7, '0', STR_PAD_LEFT);

    $lead = (new TherapistLead)->forceFill(array_merge([
        'name' => $name,
        'phone' => '+'.$digits,
        'phone_digits' => $digits,
        'status' => TherapistLeadStatus::NotContacted->value,
    ], $attributes));
    $lead->save();

    return $lead;
}

/**
 * @param  array<string, mixed>  $input
 * @return list<string>
 */
function trNames(array $input): array
{
    $filters = TherapistLeadFilterData::fromArray($input);

    return app(ITherapistLeadRepository::class)
        ->paginate($filters, $filters->perPage)
        ->getCollection()
        ->pluck('name')
        ->all();
}

it('binds the repository interface', function (): void {
    expect(app(ITherapistLeadRepository::class))->toBeInstanceOf(App\Domains\PublicIntake\TherapistLeads\Repositories\TherapistLeadRepository::class);
});

it('searches name, phone digits, Instagram handle, email and city', function (): void {
    trLead('Cedar Clinic', ['city' => 'Tripoli']);
    trLead('Mail Match', ['phone' => null, 'phone_digits' => null, 'email' => 'desk@physio-mail.example']);
    trLead('Phone Match', ['phone' => '+96170555444', 'phone_digits' => '96170555444']);
    trLead('Insta Match', ['phone' => null, 'phone_digits' => null, 'instagram_handle' => 'move_well']);
    trLead('City Match', ['city' => 'Zahle']);

    expect(trNames(['search' => 'cedar']))->toBe(['Cedar Clinic'])
        ->and(trNames(['search' => '70 555']))->toBe(['Phone Match'])
        ->and(trNames(['search' => '@Move_Well']))->toBe(['Insta Match'])
        ->and(trNames(['search' => 'zah']))->toBe(['City Match'])
        ->and(trNames(['search' => 'PHYSIO-MAIL']))->toBe(['Mail Match'])
        ->and(trNames(['search' => 'desk@physio-mail.example']))->toBe(['Mail Match'])
        ->and(trNames(['search' => '%']))->toBe([]);
});

it('filters by status, source, type, region, batch, contact method and overdue', function (): void {
    trLead('Interested', ['status' => TherapistLeadStatus::Interested->value]);
    trLead('Maps', ['source' => TherapistLeadSource::GoogleMaps->value]);
    trLead('Clinic', ['type' => TherapistLeadType::Clinic->value]);
    trLead('Metn', ['region' => 'Metn']);
    trLead('Batch', ['import_batch' => '2026-11-15']);
    trLead('Insta Only', ['phone' => null, 'phone_digits' => null, 'instagram_handle' => 'only_insta']);
    trLead('Email Only', ['phone' => null, 'phone_digits' => null, 'email' => 'only@mail.example']);
    trLead('Insta And Email', ['phone' => null, 'phone_digits' => null, 'instagram_handle' => 'insta_mail', 'email' => 'insta@mail.example']);
    trLead('Overdue', ['follow_up_date' => now()->subDay()->toDateString(), 'status' => TherapistLeadStatus::Contacted->value]);
    trLead('Overdue But Closed', ['follow_up_date' => now()->subDay()->toDateString(), 'status' => TherapistLeadStatus::Subscribed->value]);

    expect(trNames(['status' => 'interested']))->toBe(['Interested'])
        ->and(trNames(['source' => 'google_maps']))->toBe(['Maps'])
        ->and(trNames(['type' => 'clinic']))->toBe(['Clinic'])
        ->and(trNames(['region' => 'Metn']))->toBe(['Metn'])
        ->and(trNames(['import_batch' => '2026-11-15']))->toBe(['Batch'])
        ->and(trNames(['contact_method' => 'instagram_only']))->toEqualCanonicalizing(['Insta Only', 'Insta And Email'])
        ->and(trNames(['contact_method' => 'email_only']))->toBe(['Email Only'])
        ->and(trNames(['contact_method' => 'phone']))->not->toContain('Insta Only')
        ->and(count(trNames(['contact_method' => 'phone'])))->toBe(7)
        ->and(trNames(['overdue_only' => true]))->toBe(['Overdue'])
        ->and(count(trNames(['status' => 'all', 'source' => 'bogus'])))->toBe(10);
});

it('sorts by each whitelisted column with nulls last and keeps the default order otherwise', function (): void {
    trLead('Bravo', ['followers' => 50, 'found_at' => '2026-11-02', 'follow_up_date' => '2026-12-02', 'status' => TherapistLeadStatus::Interested->value, 'created_at' => now()->subDays(3)]);
    trLead('alpha', ['followers' => 500, 'found_at' => '2026-11-01', 'follow_up_date' => null, 'status' => TherapistLeadStatus::Subscribed->value, 'created_at' => now()->subDays(2)]);
    trLead('Charlie', ['followers' => null, 'found_at' => null, 'follow_up_date' => '2026-12-01', 'status' => TherapistLeadStatus::NotContacted->value, 'created_at' => now()->subDay()]);

    expect(trNames(['sort' => 'name']))->toBe(['alpha', 'Bravo', 'Charlie'])
        ->and(trNames(['sort' => 'name', 'direction' => 'desc']))->toBe(['Charlie', 'Bravo', 'alpha'])
        ->and(trNames(['sort' => 'followers', 'direction' => 'desc']))->toBe(['alpha', 'Bravo', 'Charlie'])
        ->and(trNames(['sort' => 'followers']))->toBe(['Bravo', 'alpha', 'Charlie'])
        ->and(trNames(['sort' => 'found_at']))->toBe(['alpha', 'Bravo', 'Charlie'])
        ->and(trNames(['sort' => 'found_at', 'direction' => 'desc']))->toBe(['Bravo', 'alpha', 'Charlie'])
        ->and(trNames(['sort' => 'follow_up_date']))->toBe(['Charlie', 'Bravo', 'alpha'])
        ->and(trNames(['sort' => 'status']))->toBe(['Charlie', 'Bravo', 'alpha'])
        ->and(trNames(['sort' => 'status', 'direction' => 'desc']))->toBe(['alpha', 'Bravo', 'Charlie'])
        ->and(trNames(['sort' => 'created_at; drop table users']))->toBe(['Charlie', 'Bravo', 'alpha']);
});

it('validates sort, direction and per page against the whitelist and config', function (): void {
    $filters = TherapistLeadFilterData::fromArray(['sort' => 'phone', 'direction' => 'sideways', 'per_page' => 7]);

    expect($filters->sort)->toBeNull()
        ->and($filters->direction)->toBe('asc')
        ->and($filters->perPage)->toBe(25)
        ->and(TherapistLeadFilterData::fromArray(['per_page' => '100'])->perPage)->toBe(100)
        ->and(TherapistLeadFilterData::fromArray(['sort' => 'followers'])->sort)->toBe(TherapistLeadSortColumn::Followers)
        ->and(TherapistLeadFilterData::fromArray(['contact_method' => 'phone'])->contactMethod)->toBe(TherapistLeadContactMethod::Phone);
});

it('paginates with the leadsPage page name', function (): void {
    foreach (range(1, 30) as $i) {
        trLead('Lead '.$i);
    }

    $page = app(ITherapistLeadRepository::class)->paginate(TherapistLeadFilterData::fromArray([]), 25, 2);

    expect($page->getPageName())->toBe('leadsPage')
        ->and($page->total())->toBe(30)
        ->and($page->count())->toBe(5);
});

it('returns summary stats in one query regardless of filters', function (): void {
    trLead('Old', ['created_at' => now()->subDays(10)]);
    trLead('New', ['created_at' => now()->subDays(2)]);
    trLead('Contacted', ['status' => TherapistLeadStatus::Contacted->value, 'created_at' => now()->subDays(20)]);
    trLead('Interested', ['status' => TherapistLeadStatus::Interested->value, 'follow_up_date' => now()->subDay()->toDateString(), 'created_at' => now()->subDays(20)]);
    trLead('Subscribed', ['status' => TherapistLeadStatus::Subscribed->value, 'follow_up_date' => now()->subDay()->toDateString(), 'created_at' => now()->subDays(20)]);

    DB::enableQueryLog();
    $stats = app(ITherapistLeadRepository::class)->stats();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(1)
        ->and($stats->total)->toBe(5)
        ->and($stats->newThisWeek)->toBe(1)
        ->and($stats->contacted)->toBe(1)
        ->and($stats->interested)->toBe(1)
        ->and($stats->subscribed)->toBe(1)
        ->and($stats->overdue)->toBe(1);
});

it('filters to leads created within the new this week window, matching the stat card', function (): void {
    config(['therapist_leads.new_this_week_days' => 7]);
    trLead('Old', ['created_at' => now()->subDays(10)]);
    trLead('Fresh', ['created_at' => now()->subDays(2)]);

    expect(trNames(['new_this_week' => true]))->toBe(['Fresh'])
        ->and(trNames(['new_this_week' => false]))->toHaveCount(2)
        ->and(app(ITherapistLeadRepository::class)->stats()->newThisWeek)->toBe(1);
});

it('lists distinct regions and import batches for the filters', function (): void {
    trLead('A', ['region' => 'Metn', 'import_batch' => '2026-11-08']);
    trLead('B', ['region' => 'Beirut', 'import_batch' => '2026-11-15']);
    trLead('C', ['region' => 'Metn']);

    $repository = app(ITherapistLeadRepository::class);

    expect($repository->regionOptions())->toBe(['Beirut', 'Metn'])
        ->and($repository->importBatchOptions())->toBe(['2026-11-15', '2026-11-08']);
});

it('enforces phone, Instagram or email at the database level', function (): void {
    // Each refused insert runs in a savepoint so the test transaction stays usable.
    expect(fn () => DB::transaction(fn () => TherapistLead::query()->create(['name' => 'Nothing', 'status' => 'not_contacted'])))
        ->toThrow(Illuminate\Database\QueryException::class, 'therapist_leads_has_contact');

    $emailOnly = TherapistLead::query()->create(['name' => 'Email Only', 'email' => 'only@mail.example', 'status' => 'not_contacted']);

    expect($emailOnly->exists)->toBeTrue()
        ->and(fn () => DB::transaction(fn () => TherapistLead::query()->create(['name' => 'Same Email', 'email' => 'only@mail.example', 'status' => 'not_contacted'])))
        ->toThrow(Illuminate\Database\QueryException::class, 'therapist_leads_email_unique');
});

it('finds leads by email in bulk and therapist accounts by email ignoring case', function (): void {
    $lead = trLead('Mail Lead', ['email' => 'lead@mail.example']);
    User::factory()->therapist()->create(['email' => 'Therapist.One@Mail.Example']);
    User::factory()->admin()->create(['email' => 'admin.person@mail.example']);

    $repository = app(ITherapistLeadRepository::class);

    expect($repository->findByEmails(['lead@mail.example', 'missing@mail.example', ''])->keys()->all())->toBe(['lead@mail.example'])
        ->and($repository->findByEmails(['lead@mail.example'])->first()?->id)->toBe($lead->id)
        ->and($repository->therapistEmailsAmong(['therapist.one@mail.example', 'admin.person@mail.example', 'nobody@mail.example']))->toBe(['therapist.one@mail.example'])
        ->and($repository->therapistEmailsAmong([]))->toBe([])
        ->and($repository->existsByEmail('lead@mail.example'))->toBeTrue()
        ->and($repository->existsByEmail('lead@mail.example', (int) $lead->id))->toBeFalse();
});

it('never links an Instagram-only lead by phone', function (): void {
    $user = User::factory()->therapist()->create(['phone' => '+96170123456']);
    $instaOnly = trLead('Insta Only', ['phone' => null, 'phone_digits' => null, 'instagram_handle' => 'insta_only']);
    $match = trLead('Match', ['phone' => '+96170123456', 'phone_digits' => '96170123456']);

    $linked = app(ITherapistLeadRepository::class)->linkConvertedUserByPhone('96170123456', '70123456', (int) $user->id);

    expect($linked)->toBe(1)
        ->and($match->refresh()->converted_user_id)->toBe($user->id)
        ->and($instaOnly->refresh()->converted_user_id)->toBeNull()
        ->and(app(ITherapistLeadRepository::class)->linkConvertedUserByPhone('', '', (int) $user->id))->toBe(0);
});

it('leaves Instagram-only leads out of the backfill matches', function (): void {
    User::factory()->therapist()->create(['phone' => '+96170123456']);
    trLead('Insta Only', ['phone' => null, 'phone_digits' => null, 'instagram_handle' => 'insta_only']);
    $match = trLead('Match', ['phone' => '+96170123456', 'phone_digits' => '96170123456']);

    $matches = app(ITherapistLeadRepository::class)->matchableUnlinkedLeads();

    expect($matches->pluck('lead_id')->map(fn ($id): int => (int) $id)->all())->toBe([(int) $match->id]);
});

it('renders an empty string for a null phone with the phoneDisplay directive', function (): void {
    expect(Blade::render('[@phoneDisplay($phone)]', ['phone' => null]))->toBe('[]')
        ->and(Blade::render('[@phoneDisplay($phone)]', ['phone' => '+96170123456']))->not->toBe('[]');
});

it('builds contact links and gives landlines no WhatsApp link', function (): void {
    $links = app(TherapistLeadContactLinks::class);
    $mobile = new TherapistLead(['phone' => '+96170123456', 'instagram_handle' => 'clinic.one', 'website' => 'https://clinic.example', 'email' => 'desk@clinic.example']);
    $landline = new TherapistLead(['phone' => '+9611234567', 'website' => 'javascript:alert(1)']);
    $instaOnly = new TherapistLead(['phone' => null]);

    expect($links->whatsappUrl($mobile))->toBe('https://wa.me/96170123456')
        ->and($links->instagramUrl($mobile))->toBe('https://www.instagram.com/clinic.one/')
        ->and($links->websiteUrl($mobile))->toBe('https://clinic.example')
        ->and($links->whatsappUrl($landline))->toBeNull()
        ->and($links->websiteUrl($landline))->toBeNull()
        ->and($links->instagramUrl($landline))->toBeNull()
        ->and($links->whatsappUrl($instaOnly))->toBeNull()
        ->and($links->emailUrl($mobile))->toBe('mailto:desk@clinic.example')
        ->and($links->emailUrl(new TherapistLead(['email' => 'not an email'])))->toBeNull()
        ->and($links->emailUrl(new TherapistLead(['email' => "o'neil?cc=x@clinic.example"])))->toBe('mailto:o%27neil%3Fcc%3Dx@clinic.example')
        ->and($links->emailUrl($instaOnly))->toBeNull();
});
