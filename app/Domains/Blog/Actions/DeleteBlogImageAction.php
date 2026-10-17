<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Services\BlogImageService;

final class DeleteBlogImageAction
{
    public function __construct(private readonly BlogImageService $service) {}

    public function execute(BlogPostImage $image): void
    {
        $this->service->delete($image);
    }
}
