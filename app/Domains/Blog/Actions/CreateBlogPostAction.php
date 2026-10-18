<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogPostService;

final class CreateBlogPostAction
{
    public function __construct(private readonly BlogPostService $service) {}

    public function execute(BlogPostData $data, int $actorId, ?string $uuid = null): BlogPost
    {
        return $this->service->create($data, $actorId, $uuid);
    }
}
