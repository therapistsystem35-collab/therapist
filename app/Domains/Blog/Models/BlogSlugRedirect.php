<?php

declare(strict_types=1);

namespace App\Domains\Blog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An old slug of a post; /{locale}/blog/{old_slug} answers 301 to the post's current URL. */
final class BlogSlugRedirect extends Model
{
    protected $fillable = ['blog_post_id', 'locale', 'old_slug'];

    /** @return BelongsTo<BlogPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(BlogPost::class, 'blog_post_id');
    }
}
