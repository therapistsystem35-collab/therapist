<?php

declare(strict_types=1);

namespace App\Domains\Blog\Models;

use App\Domains\Blog\Enums\BlogImageRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class BlogPostImage extends Model
{
    protected $fillable = ['uuid', 'blog_post_id', 'role', 'storage_prefix', 'width', 'height', 'alt', 'caption', 'byte_size'];

    protected function casts(): array
    {
        return ['role' => BlogImageRole::class, 'width' => 'integer', 'height' => 'integer', 'byte_size' => 'integer'];
    }

    /** @return BelongsTo<BlogPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(BlogPost::class, 'blog_post_id');
    }

    /** @return array{width:int,height:int} */
    public function variantDimensions(string $variant): array
    {
        $width = min($this->width, $variant === 'card' ? 800 : 1600);

        return ['width' => $width, 'height' => max(1, (int) round($this->height * ($width / $this->width)))];
    }
}
