<?php

declare(strict_types=1);

use App\Core\Support\Like;
use App\Core\Support\NameSearchService;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The users "contains" searches must be answerable from the trigram indexes. With sequential scans
 * switched off, the plan names the index only when the searched expression is exactly the indexed one,
 * so an edit to NameSearchService that drifts from the migration fails here instead of in production.
 */
function userSearchPlan(Builder $query): string
{
    DB::statement('SET LOCAL enable_seqscan = off');

    $rows = DB::select('EXPLAIN '.$query->toBase()->toSql(), $query->toBase()->getBindings());

    return implode("\n", array_map(static fn (object $row): string => (string) $row->{'QUERY PLAN'}, $rows));
}

dataset('name search tiers', [
    'contains' => [1],
    'trigram similarity' => [2],
]);

it('answers a name search tier from the users trigram indexes', function (int $tier): void {
    $query = User::query()->select('users.id');
    app(NameSearchService::class)->applyTier($query, 'users.', 'hawthorne', includeMiddleName: true, tier: $tier);

    $plan = userSearchPlan($query);

    expect($plan)->not->toContain('Seq Scan')
        ->and($plan)->toContain('users_first_name_trgm_idx')
        ->and($plan)->toContain('users_last_name_trgm_idx')
        ->and($plan)->toContain('users_middle_name_trgm_idx')
        ->and($plan)->toContain('users_full_name_trgm_idx')
        ->and($plan)->toContain('users_full_name_middle_trgm_idx');
})->with('name search tiers');

it('answers the email and phone branches of a list search from the users trigram indexes', function (): void {
    $like = Like::contains('7123');
    $query = User::query()->select('users.id')
        ->where(fn (Builder $q) => $q->whereRaw('users.email ILIKE ?', [$like])->orWhere('users.phone', 'LIKE', $like));

    $plan = userSearchPlan($query);

    expect($plan)->not->toContain('Seq Scan')
        ->and($plan)->toContain('users_email_trgm_idx')
        ->and($plan)->toContain('users_phone_trgm_idx');
});

it('matches a typed % or _ literally instead of listing every patient', function (): void {
    $therapist = makeTherapistProfile();
    makePatient((int) $therapist->user_id)->user->update(['first_name' => 'Aurelia', 'last_name' => 'Hawthorne']);
    makePatient((int) $therapist->user_id)->user->update(['first_name' => 'Roland', 'last_name' => 'Smith']);

    $repo = app(PhysioPatientListRepository::class);
    $therapistUserId = (int) $therapist->user_id;

    expect($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: '%')))->toHaveCount(0)
        ->and($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: '_')))->toHaveCount(0)
        ->and($repo->listForTherapist($therapistUserId, new PhysioPatientListFilterData(search: 'aurelia')))->toHaveCount(1);
});

it('escapes LIKE wildcards and the escape character', function (): void {
    expect(Like::contains('50%_off\\'))->toBe('%50\\%\\_off\\\\%')
        ->and(Like::escape('plain'))->toBe('plain');
});
