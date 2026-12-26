<?php

declare(strict_types=1);

namespace App\Domains\Storage\Models;

use App\Domains\Users\Models\User;
use Database\Factories\FileUsageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileUsage extends Model
{
    /** @use HasFactory<FileUsageFactory> */
    use HasFactory;

    protected static function newFactory(): FileUsageFactory
    {
        return FileUsageFactory::new();
    }

    protected $table = 'file_usage';

    protected $fillable = [
        'user_id',
        'uploaded_by',
        'source_type',
        'source_id',
        'file_name',
        'file_size',
        'file_path',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'uploaded_by' => 'integer',
            'source_id' => 'integer',
            'file_size' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeForSource(Builder $query, string $sourceType): Builder
    {
        return $query->where('source_type', $sourceType);
    }
}
