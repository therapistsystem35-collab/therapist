<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogPostService;

final class DeleteBlogPostAction
{
    public function __construct(private readonly BlogPostService $service) {}

    /** Moves the post to the trash (restorable); `permanently` also removes its row and images for good. */
    public function execute(BlogPost $post, bool $permanently = false): void
    {
        $permanently ? $this->service->forceDelete($post) : $this->service->delete($post);
    }
}
