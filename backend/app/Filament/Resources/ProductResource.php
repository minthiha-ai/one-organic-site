<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Resources\ProductResource\RelationManagers\VariantsRelationManager;
use App\Models\Category;
use App\Models\Product;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Resources\Concerns\Translatable;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProductResource extends Resource
{
    use Translatable;

    protected static ?string $model = Product::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationGroup = 'Catalog';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Product line')
                    ->description('Shared across every size/variant of this product — e.g. all Virgin Coconut Oil sizes.')
                    ->schema([
                        Forms\Components\Select::make('category_id')
                            ->relationship('category', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Category $record) => $record->name)
                            ->required()
                            ->searchable()
                            ->preload(),
                        Forms\Components\TextInput::make('name')
                            ->required(fn ($livewire) => ($livewire->activeLocale ?? 'en') === 'en')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (string $operation, $state, Set $set, $livewire) => $operation === 'create' && ($livewire->activeLocale ?? 'en') === 'en' ? $set('slug', str($state)->slug()) : null),
                        Forms\Components\TextInput::make('slug')
                            ->required()
                            ->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('script_eyebrow')
                            ->helperText('Small script-font line above the heading, e.g. "one of earth\'s greatest gifts to mankind".'),
                        Forms\Components\TextInput::make('tagline')
                            ->helperText('Short marketing line, e.g. "Cold-pressed and centrifuge-extracted...".'),
                        Forms\Components\Textarea::make('description')
                            ->rows(6)
                            ->helperText('In Thai this starts as the Shopee listing text, copied as written.')
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('brand')
                            ->helperText('As on Shopee, e.g. "Oneorganic(วันออร์แกนิค)".'),
                        Forms\Components\TextInput::make('country_of_origin'),
                        Forms\Components\TextInput::make('shopee_category_id')
                            ->label('Shopee category ID')
                            ->numeric(),
                        Forms\Components\TextInput::make('shopee_category_path')
                            ->label('Shopee category'),
                        Forms\Components\TextInput::make('shopee_url')
                            ->label('Shopee URL')
                            ->url()
                            ->helperText('Used when no variant has its own Shopee link set.')
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('sort_order')
                            ->required()
                            ->numeric()
                            ->default(0),
                        Forms\Components\Toggle::make('is_active')
                            ->required()
                            ->default(true),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Photo gallery')
                    ->description('Shown under the main picture on every size of this product, after that size\'s own photos. Drag to reorder; the first photo is the first thumbnail. Products with one Shopee listing per variant (the soaps) keep their gallery on each variant instead.')
                    ->schema([
                        Forms\Components\SpatieMediaLibraryFileUpload::make('gallery')
                            ->collection('gallery')
                            ->multiple()
                            ->reorderable()
                            ->image()
                            ->imageEditor()
                            ->hiddenLabel(),
                    ])
                    ->collapsible(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('category.name')
                    ->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->searchable(query: fn ($query, string $search) => $query->whereTranslationLike('name', $search)),
                Tables\Columns\TextColumn::make('brand')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('variants_count')
                    ->counts('variants')
                    ->label('Variants'),
                Tables\Columns\TextColumn::make('sort_order')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('sort_order')
            ->filters([
                Tables\Filters\SelectFilter::make('category')
                    ->relationship('category', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Category $record) => $record->name),
                Tables\Filters\TernaryFilter::make('is_active'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            VariantsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
