<?php

namespace App\Filament\Resources\ListingPackages;

use App\Filament\Resources\ListingPackages\Pages\CreateListingPackage;
use App\Filament\Resources\ListingPackages\Pages\EditListingPackage;
use App\Filament\Resources\ListingPackages\Pages\ListListingPackages;
use App\Models\ListingPackage;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class ListingPackageResource extends Resource
{
    protected static ?string $model = ListingPackage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    public static function getModelLabel(): string
    {
        return 'باقة إعلانات';
    }

    public static function getPluralModelLabel(): string
    {
        return 'باقات الإعلانات';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'إعلانات المستخدمين والباقات';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم الباقة')
                ->placeholder('مثال: باقة 5 إعلانات أو الباقة المفتوحة')
                ->required()
                ->maxLength(255),
            TextInput::make('price')
                ->label('سعر الباقة (ج.م)')
                ->numeric()
                ->minValue(0)
                ->required()
                ->suffix('ج.م'),
            TextInput::make('max_listings')
                ->label('عدد الإعلانات الإضافية المسموح بها')
                ->numeric()
                ->minValue(0)
                ->default(5)
                ->required()
                ->helperText('اكتب 0 لجعل عدد الإعلانات غير محدود خلال مدة الباقة'),
            TextInput::make('duration_days')
                ->label('مدة الباقة (بالأيام)')
                ->numeric()
                ->minValue(1)
                ->default(30)
                ->required()
                ->suffix('يوم'),
            TextInput::make('sort')
                ->label('الترتيب')
                ->numeric()
                ->default(0),
            Toggle::make('is_active')
                ->label('مفعّلة للعملاء')
                ->default(true),
            Textarea::make('description')
                ->label('وصف ومميزات الباقة')
                ->rows(3)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الباقة')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('price')
                    ->label('السعر')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0) . ' ج.م')
                    ->sortable(),
                TextColumn::make('max_listings')
                    ->label('عدد الإعلانات')
                    ->badge()
                    ->color('primary')
                    ->formatStateUsing(fn (int $state) => $state === 0 ? 'غير محدود' : "+{$state} إعلان"),
                TextColumn::make('duration_days')
                    ->label('المدة')
                    ->formatStateUsing(fn ($state) => "{$state} يوم"),
                ToggleColumn::make('is_active')
                    ->label('مفعّلة'),
            ])
            ->defaultSort('sort', 'asc')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListListingPackages::route('/'),
            'create' => CreateListingPackage::route('/create'),
            'edit' => EditListingPackage::route('/{record}/edit'),
        ];
    }
}
