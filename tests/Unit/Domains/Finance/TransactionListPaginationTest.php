<?php

declare(strict_types=1);

use App\Domains\Finance\Interface\Repositories\ITransactionRepository;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Therapists\Models\TherapistProfile;
use Carbon\Carbon;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function paginationIncomeCat(): TransactionCategory
{
    return TransactionCategory::firstOrCreate(
        ['therapist_id' => null, 'type' => 'income', 'name' => 'Session Fees'],
    );
}

function createPaginatedTransaction(int $therapistId, string $date, TransactionCategory $category): Transaction
{
    return Transaction::create([
        'therapist_id'            => $therapistId,
        'transaction_category_id' => $category->id,
        'type'                    => 'income',
        'amount'                  => '100.00',
        'transaction_date'        => $date,
    ]);
}

beforeEach(function (): void {
    (new \App\Domains\Finance\Database\Seeders\TransactionCategorySeeder())->run();
});

it('listForTherapist returns a CursorPaginator', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $category  = paginationIncomeCat();

    createPaginatedTransaction($therapist->user_id, '2026-06-10', $category);
    createPaginatedTransaction($therapist->user_id, '2026-06-11', $category);
    createPaginatedTransaction($therapist->user_id, '2026-06-12', $category);

    $from = Carbon::parse('2026-06-01');
    $to   = Carbon::parse('2026-06-30');

    $result = app(ITransactionRepository::class)->listForTherapist((int) $therapist->user_id, $from, $to);

    expect($result)->toBeInstanceOf(CursorPaginator::class)
        ->and($result->count())->toBe(3);
});

it('returns at most perPage transactions per page', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $category  = paginationIncomeCat();

    for ($i = 1; $i <= 25; $i++) {
        createPaginatedTransaction($therapist->user_id, '2026-06-10', $category);
    }

    $from = Carbon::parse('2026-06-01');
    $to   = Carbon::parse('2026-06-30');

    $result = app(ITransactionRepository::class)->listForTherapist(
        (int) $therapist->user_id,
        $from,
        $to,
        perPage: 20,
    );

    expect($result->count())->toBeLessThanOrEqual(20)
        ->and($result->hasMorePages())->toBeTrue();
});

it('filters transactions to the requested date range', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $category  = paginationIncomeCat();

    createPaginatedTransaction($therapist->user_id, '2026-06-10', $category);
    createPaginatedTransaction($therapist->user_id, '2026-05-15', $category);

    $from = Carbon::parse('2026-06-01');
    $to   = Carbon::parse('2026-06-30');

    $result = app(ITransactionRepository::class)->listForTherapist((int) $therapist->user_id, $from, $to);

    expect($result->count())->toBe(1);
});

it('eager loads the category relation to prevent N+1', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $category  = paginationIncomeCat();

    createPaginatedTransaction($therapist->user_id, '2026-06-10', $category);
    createPaginatedTransaction($therapist->user_id, '2026-06-11', $category);
    createPaginatedTransaction($therapist->user_id, '2026-06-12', $category);

    $from = Carbon::parse('2026-06-01');
    $to   = Carbon::parse('2026-06-30');

    $result = app(ITransactionRepository::class)->listForTherapist((int) $therapist->user_id, $from, $to);

    foreach ($result as $transaction) {
        expect($transaction->relationLoaded('category'))->toBeTrue();
    }
});

it('does not return transactions from another therapist', function (): void {
    $therapistA = TherapistProfile::factory()->create();
    $therapistB = TherapistProfile::factory()->create();
    $category   = paginationIncomeCat();

    createPaginatedTransaction($therapistA->user_id, '2026-06-10', $category);
    createPaginatedTransaction($therapistA->user_id, '2026-06-11', $category);
    createPaginatedTransaction($therapistA->user_id, '2026-06-12', $category);
    createPaginatedTransaction($therapistB->user_id, '2026-06-10', $category);
    createPaginatedTransaction($therapistB->user_id, '2026-06-11', $category);

    $from = Carbon::parse('2026-06-01');
    $to   = Carbon::parse('2026-06-30');

    $result = app(ITransactionRepository::class)->listForTherapist((int) $therapistA->user_id, $from, $to);

    expect($result->count())->toBe(3);

    foreach ($result as $transaction) {
        expect($transaction->therapist_id)->toBe($therapistA->user_id);
    }
});

it('advances pages via encoded cursor', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $category  = paginationIncomeCat();

    for ($i = 1; $i <= 25; $i++) {
        createPaginatedTransaction($therapist->user_id, '2026-06-10', $category);
    }

    $from = Carbon::parse('2026-06-01');
    $to   = Carbon::parse('2026-06-30');
    $repo = app(ITransactionRepository::class);

    $page1 = $repo->listForTherapist((int) $therapist->user_id, $from, $to, perPage: 20);
    $next  = $page1->nextCursor();

    expect($next)->not->toBeNull();

    $page2 = $repo->listForTherapist(
        (int) $therapist->user_id,
        $from,
        $to,
        perPage: 20,
        cursor: Cursor::fromEncoded($next->encode()),
    );

    expect($page2->count())->toBe(5);
});

it('countForTherapistInPeriod matches filtered rows', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $category  = paginationIncomeCat();

    createPaginatedTransaction($therapist->user_id, '2026-06-10', $category);
    createPaginatedTransaction($therapist->user_id, '2026-06-11', $category);
    createPaginatedTransaction($therapist->user_id, '2026-06-12', $category);
    createPaginatedTransaction($therapist->user_id, '2026-06-13', $category);
    createPaginatedTransaction($therapist->user_id, '2026-05-01', $category);

    $from = Carbon::parse('2026-06-01');
    $to   = Carbon::parse('2026-06-30');

    expect(app(ITransactionRepository::class)->countForTherapistInPeriod((int) $therapist->user_id, $from, $to))->toBe(4);
});

it('listForTherapist with null range returns all therapist transactions', function (): void {
    $therapist = TherapistProfile::factory()->create();
    $category  = paginationIncomeCat();

    createPaginatedTransaction($therapist->user_id, '2025-01-01', $category);
    createPaginatedTransaction($therapist->user_id, '2026-06-10', $category);
    createPaginatedTransaction($therapist->user_id, '2026-12-31', $category);

    $result = app(ITransactionRepository::class)->listForTherapist(
        (int) $therapist->user_id,
        null,
        null,
        perPage: 20,
    );

    expect($result)->toBeInstanceOf(CursorPaginator::class)
        ->and($result->count())->toBe(3)
        ->and(app(ITransactionRepository::class)->countForTherapistInPeriod((int) $therapist->user_id, null, null))->toBe(3);
});
