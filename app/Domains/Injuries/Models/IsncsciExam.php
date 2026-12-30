<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One ISNCSCI (ASIA) exam of a case. `scores` holds the raw entries per side:
 * `{right: {motor: {C5: '5', …}, light_touch: {C2: '2', …}, pin_prick: {…}}, left: {…}}`; a cell not entered yet is absent.
 *
 * @property int $id
 * @property int $injury_id
 * @property Carbon $exam_date
 * @property int|null $examiner_id
 * @property string $examiner_name
 * @property string $status
 * @property array<string, array<string, array<string, string>>> $scores
 * @property string|null $voluntary_anal_contraction
 * @property string|null $deep_anal_pressure
 * @property string|null $right_lowest_non_key_muscle
 * @property string|null $left_lowest_non_key_muscle
 * @property string|null $comments
 * @property array<string, mixed>|null $results
 * @property string|null $calculator_version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class IsncsciExam extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_COMPLETED = 'completed';

    protected $table = 'case_isncsci_exams';

    protected $fillable = [
        'injury_id',
        'exam_date',
        'examiner_id',
        'examiner_name',
        'status',
        'scores',
        'voluntary_anal_contraction',
        'deep_anal_pressure',
        'right_lowest_non_key_muscle',
        'left_lowest_non_key_muscle',
        'comments',
        'results',
        'calculator_version',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'exam_date' => 'date',
            'scores' => 'array',
            'results' => 'array',
            'comments' => 'encrypted',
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
    public function examiner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'examiner_id');
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }
}
