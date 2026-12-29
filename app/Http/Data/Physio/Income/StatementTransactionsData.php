<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Income;

use App\Http\Data\Shared\CursorPageMetaData;
use Spatie\LaravelData\Data;

/** A cursor page of the statement's transactions; `total` counts every one in the period. */
final class StatementTransactionsData extends Data
{
    /**
     * @param  list<IncomeTransactionData>  $rows
     */
    public function __construct(
        public int $total,
        public CursorPageMetaData $meta,
        public array $rows,
    ) {}
}
