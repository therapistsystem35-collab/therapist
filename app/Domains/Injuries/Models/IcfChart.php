<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Models;

use App\Domains\Injuries\Support\IcfItems;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One ICF chart of a case. `items` is every item of the six boxes, in order (see IcfItems for the shape):
 * `[{id, box, text, qualifier, polarity, code, source}, …]`.
 *
 * @property int $id
 * @property int $injury_id
 * @property Carbon $chart_date
 * @property string|null $title
 * @property list<array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}> $items
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class IcfChart extends Model
{
    protected $table = 'case_icf_charts';

    protected $fillable = [
        'injury_id',
        'chart_date',
        'title',
        'items',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'chart_date' => 'date',
            'items' => 'encrypted:array',
            'notes' => 'encrypted',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Injury, $this> */
    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The stored items, cleaned (an item the current rules would not accept is left out).
     *
     * @return list<array{id: string, box: string, text: string, qualifier: int|null, polarity: string|null, code: string|null, source: string|null}>
     */
    public function cleanItems(): array
    {
        return IcfItems::normalize($this->items);
    }
}
