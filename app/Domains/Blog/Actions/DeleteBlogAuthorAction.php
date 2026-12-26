<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Services\BlogAuthorService;

final class DeleteBlogAuthorAction
{
    public function __construct(private readonly BlogAuthorService $service) {}

    public function execute(BlogAuthor $author): void
    {
        $this->service->delete($author);
    }
}
