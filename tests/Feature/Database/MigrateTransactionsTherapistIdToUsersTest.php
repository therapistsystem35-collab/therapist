<?php

declare(strict_types=1);

use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;

it('stores therapist user id on new transaction rows', function (): void {
    (new TransactionCategorySeeder())->run();

    $profile = TherapistProfile::factory()->create();

    $category = TransactionCategory::query()
        ->whereNull('therapist_id')
        ->where('name', 'Session Fees')
        ->firstOrFail();

    $transaction = Transaction::query()->create([
        'therapist_id'            => $profile->user_id,
        'transaction_category_id' => $category->id,
        'type'                    => 'income',
        'amount'                  => '150.00',
        'transaction_date'        => now()->toDateString(),
    ]);

    expect((int) $transaction->therapist_id)->toBe((int) $profile->user_id);

    $stored = (int) DB::table('transactions')
        ->where('id', $transaction->id)
        ->value('therapist_id');

    expect($stored)->toBe((int) $profile->user_id);
});
