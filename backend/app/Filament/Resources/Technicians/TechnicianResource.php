<?php

namespace App\Filament\Resources\Technicians;

use App\Filament\Resources\Technicians\Pages\CreateTechnician;
use App\Filament\Resources\Technicians\Pages\EditTechnician;
use App\Filament\Resources\Technicians\Pages\ListTechnicians;
use App\Models\Technician;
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

class TechnicianResource extends Resource
{
    protected static ?string $model = Technician::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    public static function getModelLabel(): string
    {
        return 'فني صيانة';
    }

    public static function getPluralModelLabel(): string
    {
        return 'فنيو الورشة';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'الورشة والصيانة';
    }

    public static function getNavigationSort(): ?int
    {
        return 3;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم الفني')
                ->required()
                ->maxLength(255),
            TextInput::make('phone')
                ->label('رقم الهاتف')
                ->tel()
                ->maxLength(30),
            TextInput::make('specialty')
                ->label('التخصص')
                ->default('صيانة شاملة')
                ->placeholder('مثال: ميكانيكا، كهرباء، صيانة دورية')
                ->maxLength(100),
            TextInput::make('commission_rate')
                ->label('نسبة العمولة (%)')
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->step('0.5')
                ->default(0)
                ->suffix('%'),
            TextInput::make('base_salary')
                ->label('الراتب الأساسي الشهري (ج.م)')
                ->numeric()
                ->minValue(0)
                ->default(0)
                ->suffix('ج.م'),
            Toggle::make('is_active')
                ->label('نشط حالياً')
                ->default(true),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->rows(3)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('اسم الفني')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('phone')
                    ->label('الهاتف')
                    ->searchable(),
                TextColumn::make('specialty')
                    ->label('التخصص')
                    ->badge()
                    ->color('info'),
                TextColumn::make('work_orders_count')
                    ->label('أوامر الشغل')
                    ->counts('workOrders')
                    ->badge()
                    ->color('primary'),
                TextColumn::make('commission_rate')
                    ->label('العمولة')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 1) . '%'),
                TextColumn::make('base_salary')
                    ->label('الراتب')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0) . ' ج.م'),
                ToggleColumn::make('is_active')
                    ->label('نشط'),
            ])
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
            'index' => ListTechnicians::route('/'),
            'create' => CreateTechnician::route('/create'),
            'edit' => EditTechnician::route('/{record}/edit'),
        ];
    }
}
