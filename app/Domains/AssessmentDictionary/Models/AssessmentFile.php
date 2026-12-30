<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An assessment document in a category. `file_path` is the private storage key, `file_name` the original name a
 * download is saved as, `title` the name physios see.
 *
 * @property int $id
 * @property int $category_id
 * @property string $title
 * @property string|null $description
 * @property string $file_path
 * @property string $file_name
 * @property string $mime_type
 * @property int $file_size
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class AssessmentFile extends Model
{
    protected $table = 'assessment_dictionary_files';

    protected $fillable = ['category_id', 'title', 'description', 'file_path', 'file_name', 'mime_type', 'file_size', 'sort_order'];

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'file_size' => 'integer',
            'sort_order' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AssessmentCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(AssessmentCategory::class, 'category_id');
    }
}
