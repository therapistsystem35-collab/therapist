<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Domains\Blog\Models\BlogCategory;
use App\Filament\Admin\Resources\BlogCategoryResource\Pages;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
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
            Section::make('Category')->schema([
                TextInput::make('slug')->required()->maxLength(160)->unique(ignoreRecord: true),
                TextInput::make('name_en')->label('English name')->required()->maxLength(120),
                TextInput::make('name_ar')->label('Arabic name')->required()->maxLength(120),
                Textarea::make('description_en')->label('English description')->rows(3),
                Textarea::make('description_ar')->label('Arabic description')->rows(3),
                TextInput::make('sort_order')->numeric()->minValue(0)->default(0)->required(),
                Toggle::make('is_active')->default(true),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name_en')->searchable()->sortable(), TextColumn::make('name_ar')->searchable(),
            TextColumn::make('slug')->searchable(), TextColumn::make('posts_count')->counts('posts')->label('Posts'),
            IconColumn::make('is_active')->boolean(), TextColumn::make('sort_order')->sortable(),
        ])->recordActions([\Filament\Actions\EditAction::make()])->defaultSort('sort_order');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListBlogCategories::route('/'), 'create' => Pages\CreateBlogCategory::route('/create'), 'edit' => Pages\EditBlogCategory::route('/{record}/edit')];
    }
}
