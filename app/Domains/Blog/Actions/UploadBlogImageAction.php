<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Services\BlogImageService;
use Illuminate\Http\UploadedFile;

final class UploadBlogImageAction
{
    public function __construct(private readonly BlogImageService $service) {}

    public function execute(BlogPost $post, UploadedFile $file, BlogImageRole $role, string $alt, ?string $imageUuid = null): BlogPostImage
    {
        return $this->service->upload($post, $file, $role, $alt, $imageUuid);
    }
}
