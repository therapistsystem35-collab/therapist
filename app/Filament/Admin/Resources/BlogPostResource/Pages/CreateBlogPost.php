<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogPostResource\Pages;

use App\Domains\Blog\Actions\CreateBlogPostAction;
use App\Domains\Blog\DTO\BlogPostData;
use App\Filament\Admin\Resources\BlogPostResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

final class CreateBlogPost extends CreateRecord
{
    protected static string $resource = BlogPostResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return app(CreateBlogPostAction::class)->execute(BlogPostData::fromArray($data), (int) auth()->id());
    }
}
