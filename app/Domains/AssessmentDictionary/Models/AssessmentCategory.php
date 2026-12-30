<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A folder of the assessment dictionary. `parent_id` null is a top-level category.
 *
 * @property int $id
 * @property string $name
 * @property int|null $parent_id
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $files_count
 * @property-read int|null $children_count
 */
final class AssessmentCategory extends Model
{
    protected $table = 'assessment_dictionary_categories';

    protected $fillable = ['name', 'parent_id', 'sort_order'];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'sort_order' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AssessmentCategory, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<AssessmentCategory, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<AssessmentFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(AssessmentFile::class, 'category_id');
    }
}
