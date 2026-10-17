<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogPostService;

final class UpdateBlogPostAction
{
    public function __construct(private readonly BlogPostService $service) {}

    public function execute(BlogPost $post, BlogPostData $data, int $actorId): BlogPost
    {
        return $this->service->update($post, $data, $actorId);
    }
}
