<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Domains\Blog\Actions\DeleteBlogCategoryAction;
use App\Domains\Blog\Models\BlogCategory;
use App\Filament\Admin\Resources\BlogCategoryResource\Pages;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

final class BlogCategoryResource extends Resource
{
    protected static ?string $model = BlogCategory::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Blog Categories';

    protected static ?int $navigationSort = 11;

    protected static ?string $recordTitleAttribute = 'name_en';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Category')->description('Categories group posts on the blog and appear as filters at the top of it.')->schema([
                TextInput::make('name_en')->label('Name (English)')->required()->maxLength(120)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set, ?BlogCategory $record): void {
                        if (! $get('slug_touched') && $record === null) {
                            $set('slug', Str::slug((string) $state));
                        }
                    }),
                TextInput::make('name_ar')->label('Name (Arabic)')
                    ->required(fn (): bool => (bool) config('blog.arabic_enabled'))->maxLength(120)
                    ->dehydrateStateUsing(fn (?string $state, Get $get): string => filled($state) ? $state : (string) $get('name_en'))
                    ->extraInputAttributes(['dir' => 'rtl']),
                Hidden::make('slug_touched')->default(false)->dehydrated(false),
                Hidden::make('slug'),
                Toggle::make('is_active')->label('Active')->default(true)
                    ->helperText('Inactive categories are hidden from the blog.'),
                Section::make('More options')->collapsible()->collapsed()->schema([
                    Textarea::make('description_en')->label('Description (English)')->rows(3)
                        ->helperText('Shown under the category title on the blog.'),
                    Textarea::make('description_ar')->label('Description (Arabic)')->rows(3)
                        ->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('sort_order')->label('Order')->numeric()->minValue(0)->default(0)
                        ->helperText('Lower numbers come first. You can also drag rows in the list.'),
                ])->columns(2)->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name_en')->label('Name (English)')->searchable()->sortable(),
                TextColumn::make('name_ar')->label('Name (Arabic)')->searchable()
                    ->extraAttributes(['dir' => 'rtl'])->visibleFrom('md'),
                TextColumn::make('slug')->label('Slug')->searchable()->visibleFrom('lg'),
                TextColumn::make('posts_count')->counts('posts')->label('Posts')->numeric(),
                ToggleColumn::make('is_active')->label('Active'),
                TextColumn::make('sort_order')->label('Order')->visibleFrom('lg'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Permanently delete category?')
                    ->modalDescription(fn (BlogCategory $record): string => $record->posts()->exists()
                        ? sprintf('This category is used by %d %s, so it cannot be deleted.', $record->posts()->count(), $record->posts()->count() === 1 ? 'post' : 'posts')
                        : 'This cannot be undone.')
                    ->action(function (BlogCategory $record): void {
                        try {
                            app(DeleteBlogCategoryAction::class)->execute($record);
                            Notification::make()->success()->title('Category deleted')->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Category not deleted')
                                ->body((string) collect($exception->errors())->flatten()->first())->send();
                        }
                    }),
            ])
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->emptyStateIcon('heroicon-o-tag')
            ->emptyStateHeading('No categories yet')
            ->emptyStateDescription('Categories group your posts on the blog, so readers can find related articles.')
            ->emptyStateActions([
                CreateAction::make()->label('Create category')->url(fn (): string => self::getUrl('create')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBlogCategories::route('/'), 'create' => Pages\CreateBlogCategory::route('/create'), 'edit' => Pages\EditBlogCategory::route('/{record}/edit')];
    }
}
