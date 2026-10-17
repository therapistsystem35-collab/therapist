<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Users\Enums\UserRole;
use App\Filament\Admin\Resources\BlogPostResource\Pages;
use App\Filament\Admin\Resources\BlogPostResource\RelationManagers\ImagesRelationManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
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
        return $schema->components([
            Section::make('Content')->description('Write the localized article and quick answer.')->schema([
                TextInput::make('title')->required()->maxLength(255),
                TextInput::make('slug')->required()->maxLength(200)->unique(ignoreRecord: true)
                    ->helperText('Permanent after the post has been published.'),
                Select::make('locale')->options(['en' => 'English', 'ar' => 'Arabic'])->required()->native(false),
                TextInput::make('translation_group_id')->label('Translation group UUID')->required()
                    ->default(fn (): string => (string) Str::uuid())->uuid()
                    ->helperText('Use the same UUID for the English and Arabic versions.'),
                Select::make('blog_category_id')->relationship('category', 'name_en')->label('Category')->searchable()->preload(),
                Textarea::make('excerpt')->required()->rows(3)->columnSpanFull(),
                Textarea::make('summary')->label('Quick answer')->required()->rows(4)->columnSpanFull()
                    ->helperText('Required: 40–60 words.'),
                MarkdownEditor::make('body')->required()->columnSpanFull()
                    ->helperText('Markdown only. Raw HTML and unsafe links are stripped when rendered.'),
            ])->columns(2),
            Section::make('FAQ')->collapsed()->schema([
                Repeater::make('faqs')->schema([
                    TextInput::make('question')->required()->maxLength(255),
                    Textarea::make('answer')->required()->rows(3),
                ])->addActionLabel('Add FAQ')->columnSpanFull(),
            ]),
            Section::make('Authorship')->schema([
                Select::make('author_id')->relationship('author', 'email', modifyQueryUsing: fn (Builder $query) => $query->where('role', UserRole::Admin->value))->required()->searchable()->preload(),
                TextInput::make('reviewer_name')->maxLength(255),
                TextInput::make('reviewer_credentials')->maxLength(255),
            ])->columns(2),
            Section::make('Images')->description('Save the post first, then upload featured and inline images below the edit form.')
                ->visibleOn('edit')->schema([]),
            Section::make('SEO')->collapsed()->schema([
                TextInput::make('meta_title')->maxLength(60)->live()->helperText(fn (?string $state): string => mb_strlen((string) $state).'/60 characters'),
                Textarea::make('meta_description')->maxLength(320)->rows(3)->live()
                    ->helperText(fn (?string $state): string => mb_strlen((string) $state).'/155 recommended characters'),
                Select::make('robots')->options(['index,follow' => 'Index, follow', 'noindex,follow' => 'No index, follow'])->default('index,follow')->required(),
                TextInput::make('published_at')->label('First published (Asia/Beirut)')->disabled()->dehydrated(false)
                    ->formatStateUsing(fn ($state) => $state instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($state)->timezone('Asia/Beirut')->format('Y-m-d H:i') : ($state ?: 'Not published')),
                TextInput::make('content_updated_at')->label('Content updated (Asia/Beirut)')->disabled()->dehydrated(false)
                    ->formatStateUsing(fn ($state) => $state instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($state)->timezone('Asia/Beirut')->format('Y-m-d H:i') : ($state ?: 'Not updated since publication')),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->searchable()->sortable()->wrap(),
            TextColumn::make('locale')->badge(),
            TextColumn::make('category.name_en')->label('Category')->placeholder('Uncategorized'),
            TextColumn::make('status')->badge(),
            TextColumn::make('published_at')->label('Published')->dateTime('Y-m-d H:i', 'Asia/Beirut')->placeholder('—')->sortable(),
            TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
        ])->filters([
            SelectFilter::make('locale')->options(['en' => 'English', 'ar' => 'Arabic']),
            SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published']),
            SelectFilter::make('blog_category_id')->relationship('category', 'name_en')->label('Category'),
        ])->recordActions([
            EditAction::make(),
            self::viewOnSiteAction(),
        ])->defaultSort('updated_at', 'desc');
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

    public static function getRelations(): array
    {
        return [ImagesRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBlogPosts::route('/'), 'create' => Pages\CreateBlogPost::route('/create'), 'edit' => Pages\EditBlogPost::route('/{record}/edit')];
    }
}
