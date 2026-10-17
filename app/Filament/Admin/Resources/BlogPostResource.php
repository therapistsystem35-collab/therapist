<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Filament\Admin\Resources\BlogPostResource\Pages;
use App\Filament\Admin\Resources\BlogPostResource\Schemas\BlogPostForm;
use App\Domains\Blog\Services\BlogContentRenderer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Actions\CreateAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

final class BlogPostResource extends Resource
{
    protected static ?string $model = BlogPost::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-newspaper';

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Blog Posts';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return BlogPostForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['featuredImage', 'category']))
            ->columns([
                ImageColumn::make('thumbnail')->label('Image')
                    ->imageHeight(48)->imageWidth(85)->extraImgAttributes(['class' => 'blog-thumb'])
                    ->getStateUsing(fn (BlogPost $record): ?string => $record->featuredImage
                        ? app(BlogContentRenderer::class)->imageUrl($record->featuredImage->setRelation('post', $record), 'card')
                        : null),
                TextColumn::make('title')->searchable()->sortable()->wrap()->weight('semibold')
                    ->extraCellAttributes(['class' => 'blog-title-cell'])
                    ->description(fn (BlogPost $record): HtmlString => new HtmlString(
                        '<span class="blog-locale-badge">'.e(strtoupper($record->locale)).'</span>',
                    )),
                TextColumn::make('category.name_en')->label('Category')->placeholder('Uncategorized')->visibleFrom('md'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state): string => self::isPublished($state) ? 'Published' : 'Draft')
                    ->color(fn ($state): string => self::isPublished($state) ? 'success' : 'gray'),
                TextColumn::make('published_at')->label('Published')->dateTime('M j, Y', 'Asia/Beirut')->placeholder('—')->sortable()->visibleFrom('lg'),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable()->visibleFrom('md')
                    ->tooltip(fn (BlogPost $record): string => $record->updated_at?->timezone('Asia/Beirut')->format('M j, Y H:i') ?? ''),
            ])
            ->filters([
                SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published']),
                SelectFilter::make('locale')->label('Language')->options(['en' => 'English', 'ar' => 'Arabic'])
                    ->visible(fn (): bool => (bool) config('blog.arabic_enabled')),
                SelectFilter::make('blog_category_id')->relationship('category', 'name_en')->label('Category'),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip('Edit'),
                self::viewOnSiteAction()->iconButton()->tooltip('View on site'),
                self::previewAction()->iconButton()->tooltip('Preview'),
            ])
            ->searchPlaceholder('Search by title')
            ->defaultSort('updated_at', 'desc')
            ->emptyStateIcon('heroicon-o-newspaper')
            ->emptyStateHeading('No blog posts yet')
            ->emptyStateDescription('Posts appear on the public blog at /en/blog once they are published.')
            ->emptyStateActions([
                CreateAction::make()->label('Write your first post')->url(fn (): string => static::getUrl('create')),
            ]);
    }

    private static function isPublished(mixed $state): bool
    {
        return $state === BlogPostStatus::Published || $state === 'published';
    }

    public static function previewAction(): Action
    {
        return Action::make('preview')
            ->label('Preview')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->url(fn (BlogPost $record): string => route('blog.preview.open', ['post' => $record->uuid]))
            ->openUrlInNewTab();
    }

    public static function viewOnSiteAction(): Action
    {
        return Action::make('viewOnSite')
            ->label('View on site')
            ->icon('heroicon-o-arrow-top-right-on-square')
            ->color('gray')
            ->url(fn (BlogPost $record): string => route('blog.show', ['locale' => $record->locale, 'slug' => $record->slug]))
            ->openUrlInNewTab()
            ->visible(fn (BlogPost $record): bool => $record->status === BlogPostStatus::Published);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBlogPosts::route('/'), 'create' => Pages\CreateBlogPost::route('/create'), 'edit' => Pages\EditBlogPost::route('/{record}/edit')];
    }
}
