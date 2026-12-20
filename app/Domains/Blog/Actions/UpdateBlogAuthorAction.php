<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Services\BlogAuthorService;
use Illuminate\Http\UploadedFile;

final class UpdateBlogAuthorAction
{
    public function __construct(private readonly BlogAuthorService $service) {}

    /** @param array<string,mixed> $data */
    public function execute(BlogAuthor $author, array $data, ?UploadedFile $photo = null, bool $removePhoto = false): BlogAuthor
    {
        return $this->service->update($author, $data, $photo, $removePhoto);
    }

    public function setActive(BlogAuthor $author, bool $active): BlogAuthor
    {
        return $this->service->setActive($author, $active);
    }
}
