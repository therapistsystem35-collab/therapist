<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BlogPostResource\RelationManagers;

use App\Domains\Blog\Actions\DeleteBlogImageAction;
use App\Domains\Blog\Actions\UploadBlogImageAction;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Services\BlogContentRenderer;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Http\UploadedFile;

final class ImagesRelationManager extends RelationManager
{
    protected static string $relationship = 'images';

    protected static ?string $title = 'Images';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('preview')->label('Preview')
                    ->getStateUsing(fn (BlogPostImage $record): string => app(BlogContentRenderer::class)->imageUrl($record, 'card')),
                TextColumn::make('role')->badge(),
                TextColumn::make('alt')->wrap()->searchable(),
                TextColumn::make('snippet')->label('Markdown snippet')->copyable()->copyMessage('Markdown copied')
                    ->getStateUsing(function (BlogPostImage $record): string {
                        $url = app(BlogContentRenderer::class)->imageUrl($record, 'hero');

                        return sprintf('![%s](%s)', str_replace([']', "\n", "\r"], '', $record->alt), $url);
                    }),
            ])
            ->headerActions([
                Action::make('upload')->label('Upload image')->icon('heroicon-o-arrow-up-tray')
                    ->form([
                        FileUpload::make('file')->label('JPEG, PNG, or WebP')->image()->storeFiles(false)->required()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(8192)
                            ->helperText('Maximum 8 MB and 6000 px. Two optimized WebP variants are created.'),
                        Select::make('role')->options(['featured' => 'Featured', 'inline' => 'Inline'])->required()->default('inline'),
                        TextInput::make('alt')->label('Alt text')->required()->maxLength(255)
                            ->helperText('Describe the image for readers who cannot see it.'),
                    ])
                    ->action(function (array $data): void {
                        $file = $data['file'];
                        if (! $file instanceof UploadedFile) {
                            throw new \InvalidArgumentException('Expected an uploaded image.');
                        }
                        app(UploadBlogImageAction::class)->execute(
                            $this->getOwnerRecord(), $file, BlogImageRole::from((string) $data['role']), (string) $data['alt'],
                        );
                        Notification::make()->success()->title('Image uploaded')->send();
                    }),
            ])
            ->recordActions([
                Action::make('delete')->color('danger')->icon('heroicon-o-trash')->requiresConfirmation()
                    ->modalHeading('Permanently delete image?')
                    ->modalDescription(fn (BlogPostImage $record): string => $this->referenceWarning($record))
                    ->action(fn (BlogPostImage $record) => app(DeleteBlogImageAction::class)->execute($record)),
            ]);
    }

    private function referenceWarning(BlogPostImage $image): string
    {
        $referenced = str_contains($this->getOwnerRecord()->body, $image->storage_prefix);

        return ($referenced ? 'Warning: this inline image is still referenced in the post body. ' : '')
            .'Its optimized files will be deleted after the database transaction commits. This cannot be undone.';
    }
}
