<?php

declare(strict_types=1);

namespace App\Domains\Templates\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the `templates:split-rom-strength` ledger: a copy (`part` rom or strength) the command made of an old
 * "ROM & Strength Assessment" entry, or `empty` when that old entry had no values to copy. `fingerprint` is what the
 * copy looked like when written, so rollback can tell a therapist's later edit apart.
 *
 * @property int $id
 * @property string $run_id
 * @property int $old_form_entry_id
 * @property int|null $new_form_entry_id
 * @property string $part
 * @property string $fingerprint
 */
final class FormEntrySplit extends Model
{
    public const PART_ROM = 'rom';

    public const PART_STRENGTH = 'strength';

    public const PART_EMPTY = 'empty';

    public const UPDATED_AT = null;

    protected $fillable = [
        'run_id',
        'old_form_entry_id',
        'new_form_entry_id',
        'part',
        'fingerprint',
    ];

    /**
     * @return BelongsTo<FormEntry, $this>
     */
    public function oldEntry(): BelongsTo
    {
        return $this->belongsTo(FormEntry::class, 'old_form_entry_id');
    }

    /**
     * @return BelongsTo<FormEntry, $this>
     */
    public function newEntry(): BelongsTo
    {
        return $this->belongsTo(FormEntry::class, 'new_form_entry_id');
    }
}
