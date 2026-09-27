<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Models;

use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExerciseDocument extends Model
{
    use HasFactory;

    public const array CATEGORIES = ['image', 'pdf', 'document'];

    protected $fillable = [
        'exercise_id', 'file_path', 'file_name', 'file_type', 'file_size',
        'formatted_file_size', 'file_hash', 'category', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['exercise_id' => 'integer', 'file_size' => 'integer', 'uploaded_by' => 'integer'];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'exercise_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Effective kind for UI/cover — based on file type first, then stored category.
     */
    public function resolvedCategory(): string
    {
        return ExerciseDocumentCategoryResolver::resolveFromStored(
            (string) ($this->file_type ?? ''),
            (string) ($this->file_name ?? ''),
            $this->category !== null ? (string) $this->category : null,
        );
    }

    public function isImage(): bool
    {
        return $this->resolvedCategory() === 'image';
    }

    public function isPdf(): bool
    {
        return $this->resolvedCategory() === 'pdf';
    }
}
