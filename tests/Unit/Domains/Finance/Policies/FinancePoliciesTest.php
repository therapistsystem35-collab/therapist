<?php

declare(strict_types=1);

use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Policies\TransactionCategoryPolicy;
use App\Domains\Finance\Policies\TransactionPolicy;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

function financePhysioUser(int $id): User
{
    $user = new User;
    $user->forceFill([
        'id' => $id,
        'role' => UserRole::Therapist,
    ]);
    $user->setRelation('therapistProfile', new TherapistProfile([
        'user_id' => $id,
        'type' => TherapistType::PhysicalTherapist,
    ]));

    return $user;
}

it('allows the owning physio to update and delete a transaction', function (): void {
    $owner = financePhysioUser(10);
    $transaction = new Transaction(['therapist_id' => 10]);
    $policy = new TransactionPolicy;

    expect($policy->create($owner))->toBeTrue()
        ->and($policy->update($owner, $transaction))->toBeTrue()
        ->and($policy->delete($owner, $transaction))->toBeTrue();
});

it('denies another physio from deleting a transaction', function (): void {
    $intruder = financePhysioUser(11);
    $transaction = new Transaction(['therapist_id' => 10]);
    $policy = new TransactionPolicy;

    expect($policy->delete($intruder, $transaction))->toBeFalse();
});

it('allows physios to view system categories but not mutate them', function (): void {
    $physio = financePhysioUser(10);
    $system = new TransactionCategory(['therapist_id' => null]);
    $owned = new TransactionCategory(['therapist_id' => 10]);
    $policy = new TransactionCategoryPolicy;

    expect($policy->view($physio, $system))->toBeTrue()
        ->and($policy->update($physio, $system))->toBeFalse()
        ->and($policy->delete($physio, $system))->toBeFalse()
        ->and($policy->update($physio, $owned))->toBeTrue()
        ->and($policy->delete($physio, $owned))->toBeTrue();
});
