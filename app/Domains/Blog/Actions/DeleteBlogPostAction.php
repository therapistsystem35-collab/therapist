<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogPostService;

final class DeleteBlogPostAction
{
    public function __construct(private readonly BlogPostService $service) {}

    public function execute(BlogPost $post): void
    {
        $this->service->delete($post);
    }
}
