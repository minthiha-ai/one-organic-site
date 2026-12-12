<?php

namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Models\Market;
use App\Models\ProductVariant;
use Filament\Forms;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\Concerns\Translatable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

class VariantsRelationManager extends RelationManager
{
    use Translatable;

    protected static string $relationship = 'variants';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Variant')
                    ->schema([
                        Forms\Components\TextInput::make('option_label')
                            ->label('Size / option')
                            ->helperText('e.g. "450ml", "With Castor Oil"')
                            ->required(fn (?ProductVariant $record, $livewire) => ! $record?->exists || ($livewire->activeLocale ?? 'en') === 'en'),
                        Forms\Components\TextInput::make('sku')
                            ->required()
                            ->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('shopee_url')
                            ->label('Shopee URL')
                            ->url()
                            ->helperText('Leave blank to fall back to the product\'s Shopee link.'),
                        Forms\Components\TextInput::make('barcode')
                            ->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('fda_registration_number')
                            ->label('อย / FDA Registration No.')
                            ->helperText('Food products. Enter it as on Shopee, without "อย". It can differ by size (the oil has two numbers).'),
                        Forms\Components\TextInput::make('cosmetic_declaration_number')
                            ->label('เลขที่จดแจ้ง (Declaration No.)')
                            ->helperText('Cosmetic products (soap) — a different registration scheme from the อย number above.'),
                        Forms\Components\TextInput::make('weight_grams')
                            ->label('Weight (g)')
                            ->numeric()
                            ->suffix('g')
                            ->helperText('Packed weight in grams. Shopee shows kilograms: 0.75 kg = 750 g. Used for SHIPPOP rate lookups.'),
                        Forms\Components\TextInput::make('length_cm')
                            ->label('Length (cm)')
                            ->numeric()
                            ->suffix('cm'),
                        Forms\Components\TextInput::make('width_cm')
                            ->label('Width (cm)')
                            ->numeric()
                            ->suffix('cm'),
                        Forms\Components\TextInput::make('height_cm')
                            ->label('Height (cm)')
                            ->numeric()
                            ->suffix('cm'),
                        Forms\Components\TextInput::make('shelf_life_months')
                            ->numeric()
                            ->suffix('months'),
                        Forms\Components\TextInput::make('sort_order')
                            ->numeric()
                            ->default(0),
                        Forms\Components\Toggle::make('is_default')
                            ->label('Default variant')
                            ->helperText('Shown first on the shop grid / product page.'),
                        Forms\Components\Toggle::make('is_active')
                            ->default(true),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Market prices and stock')
                    ->description('Each market has its own price, currency and stock. A variant is shown in a market only when it is available there and has a price.')
                    ->schema(Market::orderBy('id')->get()->map(fn (Market $market) => $this->marketFieldset($market))->all()),

                Forms\Components\Section::make('Shopee listing')
                    ->description('Copied from Shopee on 26.11.19. The title and description are kept in Thai as written; pick a language above the table to see each.')
                    ->schema([
                        Forms\Components\TextInput::make('shopee_item_id')
                            ->label('Shopee item ID')
                            ->numeric(),
                        Forms\Components\TextInput::make('shopee_model_id')
                            ->label('Shopee variation (model) ID')
                            ->numeric(),
                        Forms\Components\TextInput::make('name')
                            ->label('Listing title')
                            ->helperText('Only for products with one Shopee listing per variant (the soaps); the oil and syrup keep theirs on the product.')
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('description')
                            ->label('Listing description')
                            ->rows(14)
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('shopee_attributes')
                            ->label('Other Shopee attributes (JSON)')
                            ->rows(8)
                            ->helperText('Oil type, sugar type, packaging, storage condition, ingredient preference... as listed on Shopee.')
                            ->rule('json')
                            ->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $state)
                            ->dehydrateStateUsing(fn ($state) => blank($state) ? null : json_decode($state, true))
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(),

                SpatieMediaLibraryFileUpload::make('image')
                    ->collection('image')
                    ->image()
                    ->imageEditor()
                    ->columnSpanFull(),

                SpatieMediaLibraryFileUpload::make('gallery')
                    ->label('Photo gallery')
                    ->helperText('Extra photos shown under the main picture, before the product\'s shared gallery. Drag to reorder.')
                    ->collection('gallery')
                    ->multiple()
                    ->reorderable()
                    ->image()
                    ->imageEditor()
                    ->columnSpanFull(),

                Forms\Components\Section::make('Product page content')
                    ->schema([
                        Forms\Components\TagsInput::make('tags')
                            ->label('Badge tags')
                            ->helperText('Small pills, e.g. "Most Popular", "Cold Pressed", "Vegan & GF"'),
                        Forms\Components\TagsInput::make('highlights')
                            ->helperText('e.g. "Low Moisture & High Purity", "Fast Absorption Into Skin"'),
                        Forms\Components\Repeater::make('usage_items')
                            ->label('Ways to use')
                            ->schema([
                                Forms\Components\TextInput::make('icon')
                                    ->helperText('Tabler icon name, e.g. "ti-flame"')
                                    ->required(),
                                Forms\Components\TextInput::make('label')
                                    ->required(),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel('Add usage item'),
                        Forms\Components\TagsInput::make('storage_instructions')
                            ->helperText('e.g. "Store in a cool, dry place."'),
                        Forms\Components\TextInput::make('lather'),
                        Forms\Components\TextInput::make('skin_type'),
                        Forms\Components\TextInput::make('moisturizing_strength'),
                        Forms\Components\Textarea::make('ingredients'),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),
            ]);
    }

    /** One market's fields, stored under `markets.{code}` and saved to market_variant. */
    protected function marketFieldset(Market $market): Forms\Components\Fieldset
    {
        $field = fn (string $name) => "markets.{$market->code}.{$name}";

        return Forms\Components\Fieldset::make($market->name.($market->is_active ? '' : ' (not live)'))
            ->schema([
                Forms\Components\Placeholder::make("placeholder_{$market->code}")
                    ->hiddenLabel()
                    ->content(new HtmlString(Blade::render('<x-filament::badge color="warning">Placeholder price: converted from the Thai price. Enter the real one to clear this.</x-filament::badge>')))
                    ->visible(fn (Forms\Get $get) => (bool) $get($field('price_is_placeholder')) && filled($get($field('price'))))
                    ->columnSpanFull(),
                Forms\Components\Hidden::make($field('price_is_placeholder')),
                Forms\Components\TextInput::make($field('price'))
                    ->label('Price')
                    ->numeric()
                    ->minValue(0)
                    ->prefix($market->currency)
                    ->required(fn (Forms\Get $get) => (bool) $get($field('is_available'))),
                Forms\Components\TextInput::make($field('compare_at_price'))
                    ->label('Compare-at price')
                    ->numeric()
                    ->minValue(0)
                    ->prefix($market->currency)
                    ->helperText('Optional, shown struck through for sale pricing.'),
                Forms\Components\TextInput::make($field('wholesale_price'))
                    ->label('Wholesale price')
                    ->numeric()
                    ->minValue(0)
                    ->prefix($market->currency)
                    ->helperText('Internal, never shown on the storefront.'),
                Forms\Components\TextInput::make($field('stock_quantity'))
                    ->label('Stock')
                    ->integer()
                    ->minValue(0)
                    ->default(0)
                    ->required(),
                Forms\Components\Toggle::make($field('is_available'))
                    ->label('Available in this market')
                    ->default($market->code === Market::DEFAULT_CODE),
            ])
            ->columns(2);
    }

    protected function marketData(ProductVariant $variant): array
    {
        $variant->load('marketVariants');

        return Market::all()->mapWithKeys(function (Market $market) use ($variant) {
            $row = $variant->forMarket($market);

            return [$market->code => [
                'price' => $row?->price,
                'compare_at_price' => $row?->compare_at_price,
                'wholesale_price' => $row?->wholesale_price,
                'stock_quantity' => $row?->stock_quantity ?? 0,
                'is_available' => (bool) $row?->is_available,
                'price_is_placeholder' => (bool) $row?->price_is_placeholder,
            ]];
        })->all();
    }

    protected function saveMarkets(ProductVariant $variant, array $markets): void
    {
        foreach ($markets as $code => $values) {
            // The flag is cleared by MarketVariant when the price changes;
            // the form only reads it.
            unset($values['price_is_placeholder']);
            $variant->setMarket($code, $values);
        }
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('option_label')
            ->columns([
                Tables\Columns\ImageColumn::make('thumb_url')
                    ->label('Image'),
                Tables\Columns\TextColumn::make('option_label')
                    ->label('Size / option'),
                Tables\Columns\TextColumn::make('sku'),
                Tables\Columns\TextColumn::make('th_price')
                    ->label('Price (TH)')
                    ->state(fn (ProductVariant $record) => $record->forMarket('th')?->price)
                    ->money('THB'),
                Tables\Columns\TextColumn::make('hk_price')
                    ->label('Price (HK)')
                    ->state(fn (ProductVariant $record) => $record->forMarket('hk')?->price)
                    ->money('HKD')
                    ->placeholder('Not priced')
                    ->badge()
                    ->color(fn (ProductVariant $record) => $record->forMarket('hk')?->price_is_placeholder ? 'warning' : 'gray')
                    ->tooltip(fn (ProductVariant $record) => $record->forMarket('hk')?->price_is_placeholder ? 'Placeholder price' : null),
                Tables\Columns\TextColumn::make('barcode')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('fda_registration_number')
                    ->label('อย / FDA No.')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('cosmetic_declaration_number')
                    ->label('Declaration No.')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('shelf_life_months')
                    ->label('Shelf life')
                    ->suffix(' months')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('shopee_item_id')
                    ->label('Shopee item')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('weight_grams')
                    ->label('Weight')
                    ->suffix('g')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('th_stock')
                    ->label('Stock (TH)')
                    ->state(fn (ProductVariant $record) => $record->forMarket('th')?->stock_quantity),
                Tables\Columns\IconColumn::make('is_default')
                    ->boolean(),
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with('marketVariants'))
            ->defaultSort('sort_order')
            ->filters([
                //
            ])
            ->headerActions([
                Tables\Actions\LocaleSwitcher::make(),
                Tables\Actions\CreateAction::make()
                    ->modalDescription('New variants are entered in English. Add the other languages by editing.')
                    ->using(function (array $data) {
                        $markets = Arr::pull($data, 'markets', []);
                        // Always English, whichever language the table is showing.
                        $driver = app($this->getFilamentTranslatableContentDriver(), ['activeLocale' => 'en']);
                        $variant = $driver->makeRecord(ProductVariant::class, $data);
                        $this->getOwnerRecord()->variants()->save($variant);
                        $this->saveMarkets($variant, $markets);

                        return $variant;
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data, ProductVariant $record) => [...$data, 'markets' => $this->marketData($record)])
                    ->using(function (ProductVariant $record, array $data) {
                        $markets = Arr::pull($data, 'markets', []);
                        app($this->getFilamentTranslatableContentDriver(), ['activeLocale' => $this->activeLocale])
                            ->updateRecord($record, $data);
                        $this->saveMarkets($record, $markets);

                        return $record;
                    }),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }
}
