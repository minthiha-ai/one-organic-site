<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MarketResource\Pages;
use App\Models\Market;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Settings of the two shops. Markets are created by migration, so there is no
 * create or delete here, and the code and currency (used in URLs, prices and
 * orders) can't be changed.
 */
class MarketResource extends Resource
{
    protected static ?string $model = Market::class;

    protected static ?string $navigationIcon = 'heroicon-o-globe-asia-australia';

    private const LOCALES = [
        'en' => 'English',
        'th' => 'Thai',
        'zh-Hant' => 'Chinese (Traditional)',
        'zh-Hans' => 'Chinese (Simplified)',
    ];

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Market')
                    ->schema([
                        Forms\Components\TextInput::make('code')->disabled(),
                        Forms\Components\TextInput::make('currency')->disabled(),
                        Forms\Components\TextInput::make('name')->required(),
                        Forms\Components\Select::make('timezone')
                            ->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                            ->searchable()
                            ->required(),
                        Forms\Components\CheckboxList::make('enabled_locales')
                            ->label('Languages')
                            ->options(self::LOCALES)
                            ->required(),
                        Forms\Components\Select::make('default_locale')
                            ->label('Default language')
                            ->options(self::LOCALES)
                            ->required()
                            ->rule(fn (Forms\Get $get) => function (string $attribute, $value, $fail) use ($get) {
                                if (! in_array($value, $get('enabled_locales') ?? [], true)) {
                                    $fail('The default language must be one of the enabled languages.');
                                }
                            }),
                        Forms\Components\Toggle::make('is_active')
                            ->label('Live')
                            ->helperText('Pages of a market are built into the website, so turning one on or off also needs a new website deploy.')
                            ->disabled(fn (?Market $record) => $record?->code === Market::DEFAULT_CODE),
                        Forms\Components\Toggle::make('membership_enabled')->label('Membership (later phase)'),
                        Forms\Components\Toggle::make('partners_enabled')->label('Partners (later phase)'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Seller')
                    ->schema([
                        Forms\Components\TextInput::make('seller_name')->label('Legal name'),
                        Forms\Components\TextInput::make('seller_registration_no')->label('Registration number'),
                        Forms\Components\Textarea::make('seller_address')->label('Address')->columnSpanFull(),
                        Forms\Components\TextInput::make('contact_email')->email(),
                        Forms\Components\TextInput::make('contact_whatsapp')->label('WhatsApp'),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name'),
                Tables\Columns\TextColumn::make('code'),
                Tables\Columns\TextColumn::make('currency'),
                Tables\Columns\TextColumn::make('seller_name')->label('Seller'),
                Tables\Columns\IconColumn::make('is_active')->label('Live')->boolean(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMarkets::route('/'),
            'edit' => Pages\EditMarket::route('/{record}/edit'),
        ];
    }
}
