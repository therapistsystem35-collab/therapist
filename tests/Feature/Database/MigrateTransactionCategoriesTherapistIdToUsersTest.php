<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;

it('stores therapist user id on new custom transaction category rows', function (): void {
    $profile = TherapistProfile::factory()->create();

    $category = TransactionCategory::query()->create([
        'therapist_id' => $profile->user_id,
        'type'         => 'expense',
        'name'         => 'Workshop Costs',
    ]);

    expect((int) $category->therapist_id)->toBe((int) $profile->user_id);

    $stored = (int) DB::table('transaction_categories')
        ->where('id', $category->id)
        ->value('therapist_id');

    expect($stored)->toBe((int) $profile->user_id);
});

it('keeps system transaction categories with null therapist_id', function (): void {
    (new TransactionCategorySeeder())->run();

    $systemCategory = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->first();

    expect($systemCategory)->not->toBeNull()
        ->and($systemCategory->therapist_id)->toBeNull();
});
