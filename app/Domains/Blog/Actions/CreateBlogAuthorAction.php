<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Services\BlogAuthorService;
use Illuminate\Http\UploadedFile;

final class CreateBlogAuthorAction
{
    public function __construct(private readonly BlogAuthorService $service) {}

    /** @param array<string,mixed> $data */
    public function execute(array $data, ?UploadedFile $photo = null): BlogAuthor
    {
        return $this->service->create($data, $photo);
    }
}
