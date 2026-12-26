<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogPostService;

final class RestoreBlogPostAction
{
    public function __construct(private readonly BlogPostService $service) {}

    public function execute(BlogPost $post, int $actorId): BlogPost
    {
        return $this->service->restore($post, $actorId);
    }
}
