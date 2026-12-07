<?php

namespace App\Filament\Resources\FinancialTransactions;

use App\Filament\Resources\FinancialTransactions\Pages\CreateFinancialTransaction;
use App\Filament\Resources\FinancialTransactions\Pages\EditFinancialTransaction;
use App\Filament\Resources\FinancialTransactions\Pages\ListFinancialTransactions;
use App\Models\FinancialTransaction;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class FinancialTransactionResource extends Resource
{
    protected static ?string $model = FinancialTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function getModelLabel(): string
    {
        return 'حركة مالية';
    }

    public static function getPluralModelLabel(): string
    {
        return 'دفتر الخزينة والمصروفات';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'الحسابات والمالية';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('بيانات القيد المالي')
                ->schema([
                    Select::make('type')
                        ->label('النوع')
                        ->options([
                            FinancialTransaction::TYPE_EXPENSE => 'مصروف',
                            FinancialTransaction::TYPE_INCOME => 'إيراد',
                        ])
                        ->default(FinancialTransaction::TYPE_EXPENSE)
                        ->live()
                        ->required(),
                    Select::make('category')
                        ->label('البند / التصنيف')
                        ->options(function ($get) {
                            if ($get('type') === FinancialTransaction::TYPE_INCOME) {
                                return [
                                    'workshop_maintenance' => 'صيانة وورشة',
                                    'store_order' => 'مبيعات المتجر',
                                    'used_bike' => 'بيع موتوسيكلات مستعملة',
                                    'other_income' => 'إيرادات أخرى',
                                ];
                            }

                            return [
                                'rent' => 'إيجار المكان',
                                'utilities' => 'كهرباء ومياه وإنترنت',
                                'salaries' => 'رواتب وعمولات الفنيين',
                                'parts_purchase' => 'شراء قطع غيار وخامات',
                                'tools' => 'عدد ومعدات ورشة',
                                'marketing' => 'تسويق وإعلانات',
                                'other_expense' => 'مصروفات نثرية وأخرى',
                            ];
                        })
                        ->required(),
                    TextInput::make('amount')
                        ->label('المبلغ الإجمالي (ج.م)')
                        ->numeric()
                        ->minValue(0.01)
                        ->step('0.01')
                        ->required()
                        ->suffix('ج.م'),
                    Select::make('payment_method')
                        ->label('طريقة الدفع / الخزينة')
                        ->options(FinancialTransaction::PAYMENT_METHOD_LABELS)
                        ->default('cash')
                        ->required(),
                    DatePicker::make('transaction_date')
                        ->label('تاريخ الحركة')
                        ->default(now()->toDateString())
                        ->required(),
                    TextInput::make('description')
                        ->label('البيان / الوصف')
                        ->required()
                        ->placeholder('مثال: إيجار الجراج شهر ديسمبر، أو فاتورة كهرباء')
                        ->maxLength(255)
                        ->columnSpanFull(),
                    Textarea::make('notes')
                        ->label('ملاحظات إضافية')
                        ->rows(2)
                        ->columnSpanFull(),
                ])
                ->columns(3)
                ->columnSpanFull(),

            Section::make('توزيع الحصص (للإيرادات فقط — اختياري)')
                ->visible(fn ($get) => $get('type') === FinancialTransaction::TYPE_INCOME)
                ->schema([
                    TextInput::make('original_amount')
                        ->label('السعر الأصلي / التكلفة (ج.م)')
                        ->numeric()
                        ->minValue(0)
                        ->step('0.01')
                        ->default(0),
                    TextInput::make('place_share')
                        ->label('حصة المكان (ج.م)')
                        ->numeric()
                        ->minValue(0)
                        ->step('0.01')
                        ->default(0),
                    TextInput::make('maintenance_share')
                        ->label('حصة الصيانة (ج.م)')
                        ->numeric()
                        ->minValue(0)
                        ->step('0.01')
                        ->default(0),
                ])
                ->columns(3)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference_number')
                    ->label('المرجع')
                    ->searchable()
                    ->badge()
                    ->sortable(),
                TextColumn::make('transaction_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('type')
                    ->label('النوع')
                    ->badge()
                    ->color(fn (string $state) => $state === 'income' ? 'success' : 'danger')
                    ->formatStateUsing(fn (string $state) => $state === 'income' ? 'إيراد' : 'مصروف'),
                TextColumn::make('category')
                    ->label('التصنيف')
                    ->formatStateUsing(fn (string $state) => FinancialTransaction::CATEGORY_LABELS[$state] ?? $state)
                    ->badge()
                    ->color('gray'),
                TextColumn::make('description')
                    ->label('البيان')
                    ->searchable()
                    ->limit(45),
                TextColumn::make('amount')
                    ->label('المبلغ')
                    ->formatStateUsing(fn ($state, FinancialTransaction $record) => ($record->type === 'expense' ? '- ' : '+ ') . number_format((float) $state, 0) . ' ج.م')
                    ->color(fn (FinancialTransaction $record) => $record->type === 'income' ? 'success' : 'danger')
                    ->weight('bold')
                    ->sortable()
                    ->summarize(Sum::make()->label('المجموع')->formatStateUsing(fn ($state) => number_format((float) $state, 0) . ' ج.م')),
                TextColumn::make('place_share')
                    ->label('حصة المكان')
                    ->formatStateUsing(fn ($state) => (float) $state > 0 ? number_format((float) $state, 0) . ' ج.م' : '—')
                    ->summarize(Sum::make()->label('إجمالي المكان')->formatStateUsing(fn ($state) => number_format((float) $state, 0) . ' ج.م'))
                    ->toggleable(),
                TextColumn::make('maintenance_share')
                    ->label('حصة الصيانة')
                    ->formatStateUsing(fn ($state) => (float) $state > 0 ? number_format((float) $state, 0) . ' ج.م' : '—')
                    ->summarize(Sum::make()->label('إجمالي الصيانة')->formatStateUsing(fn ($state) => number_format((float) $state, 0) . ' ج.م'))
                    ->toggleable(),
                TextColumn::make('payment_method')
                    ->label('طريقة الدفع')
                    ->formatStateUsing(fn (string $state) => FinancialTransaction::PAYMENT_METHOD_LABELS[$state] ?? $state)
                    ->badge()
                    ->color('info'),
            ])
            ->defaultSort('transaction_date', 'desc')
            ->filters([
                SelectFilter::make('type')
                    ->label('النوع')
                    ->options([
                        'income' => 'إيراد',
                        'expense' => 'مصروف',
                    ]),
                SelectFilter::make('category')
                    ->label('التصنيف')
                    ->options(FinancialTransaction::CATEGORY_LABELS),
                SelectFilter::make('payment_method')
                    ->label('طريقة الدفع')
                    ->options(FinancialTransaction::PAYMENT_METHOD_LABELS),
                Filter::make('date_range')
                    ->form([
                        DatePicker::make('from')->label('من تاريخ'),
                        DatePicker::make('to')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('transaction_date', '>=', $d))
                            ->when($data['to'] ?? null, fn ($q, $d) => $q->whereDate('transaction_date', '<=', $d));
                    }),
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
            'index' => ListFinancialTransactions::route('/'),
            'create' => CreateFinancialTransaction::route('/create'),
            'edit' => EditFinancialTransaction::route('/{record}/edit'),
        ];
    }

    public static function mutateBeforeCreate(array $data): array
    {
        $data['source_type'] = null;
        $data['source_id'] = null;
        $data['recorded_by'] = Auth::id();

        return $data;
    }
}
