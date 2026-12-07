<?php

namespace App\Filament\Resources\WorkOrders;

use App\Filament\Resources\WorkOrders\Pages\CreateWorkOrder;
use App\Filament\Resources\WorkOrders\Pages\EditWorkOrder;
use App\Filament\Resources\WorkOrders\Pages\ListWorkOrders;
use App\Models\FinancialTransaction;
use App\Models\Product;
use App\Models\Service;
use App\Models\Technician;
use App\Models\User;
use App\Models\UserBike;
use App\Models\WorkOrder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class WorkOrderResource extends Resource
{
    protected static ?string $model = WorkOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    public static function getModelLabel(): string
    {
        return 'أمر شغل صيانة';
    }

    public static function getPluralModelLabel(): string
    {
        return 'أوامر الشغل (الورشة)';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'الورشة والصيانة';
    }

    public static function getNavigationSort(): ?int
    {
        return 0;
    }

    public static function getNavigationBadge(): ?string
    {
        $active = WorkOrder::whereIn('status', ['pending', 'inspecting', 'in_progress', 'waiting_parts', 'ready'])->count();

        return $active > 0 ? (string) $active : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('بيانات العميل والموتوسيكل')
                ->schema([
                    Select::make('source')
                        ->label('مصدر أمر الشغل')
                        ->options([
                            'walk_in' => 'زيارة مباشرة للورشة (Walk-in)',
                            'booking' => 'حجز أونلاين من الموقع',
                        ])
                        ->default('walk_in')
                        ->required(),
                    Select::make('user_id')
                        ->label('حساب العميل (اختياري)')
                        ->relationship('user', 'name')
                        ->searchable()
                        ->preload()
                        ->live()
                        ->afterStateUpdated(function ($state, $set) {
                            if (!$state) {
                                return;
                            }
                            $user = User::with('bikes')->find($state);
                            if ($user) {
                                $set('customer_name', $user->name);
                                $set('customer_phone', $user->phone);
                                $firstBike = $user->bikes->first();
                                if ($firstBike) {
                                    $set('user_bike_id', $firstBike->id);
                                    $set('bike_model', $firstBike->model_name ?: $firstBike->bike_model_code);
                                    $set('bike_plate', $firstBike->plate);
                                    $set('odometer_in', $firstBike->odometer);
                                }
                            }
                        }),
                    Select::make('user_bike_id')
                        ->label('موتوسيكل مسجّل للعميل')
                        ->options(fn ($get) => $get('user_id')
                            ? UserBike::where('user_id', $get('user_id'))->get()->mapWithKeys(fn ($b) => [$b->id => trim(($b->model_name ?: $b->bike_model_code) . ($b->plate ? " ({$b->plate})" : ''))])->toArray()
                            : [])
                        ->live()
                        ->afterStateUpdated(function ($state, $set) {
                            if (!$state) {
                                return;
                            }
                            $bike = UserBike::find($state);
                            if ($bike) {
                                $set('bike_model', $bike->model_name ?: $bike->bike_model_code);
                                $set('bike_plate', $bike->plate);
                                $set('odometer_in', $bike->odometer);
                            }
                        }),
                    TextInput::make('customer_name')
                        ->label('اسم العميل')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('customer_phone')
                        ->label('رقم الهاتف')
                        ->tel()
                        ->required()
                        ->maxLength(30),
                    TextInput::make('bike_model')
                        ->label('موديل الموتوسيكل')
                        ->placeholder('مثال: Zontes ZT350-T')
                        ->maxLength(120),
                    TextInput::make('bike_plate')
                        ->label('رقم اللوحة')
                        ->maxLength(60),
                    TextInput::make('odometer_in')
                        ->label('قراءة العداد الحالية (كم)')
                        ->numeric()
                        ->minValue(0),
                    TextInput::make('next_service_km')
                        ->label('الصيانة القادمة عند (كم)')
                        ->numeric()
                        ->minValue(0),
                ])
                ->columns(3)
                ->columnSpanFull(),

            Section::make('حالة الصيانة والفني المسؤول')
                ->schema([
                    Select::make('status')
                        ->label('مرحلة الصيانة')
                        ->options(WorkOrder::STATUS_LABELS)
                        ->default('pending')
                        ->required(),
                    Select::make('technician_id')
                        ->label('الفني المسؤول')
                        ->options(fn () => Technician::where('is_active', true)->pluck('name', 'id')->toArray())
                        ->searchable()
                        ->preload()
                        ->placeholder('اختر الفني'),
                    Textarea::make('complaint')
                        ->label('شكوى العميل / المطلوب عمله')
                        ->rows(2)
                        ->columnSpanFull(),
                    Textarea::make('diagnosis')
                        ->label('تقرير الفحص الفني (يظهر للعميل في حسابه)')
                        ->rows(2)
                        ->columnSpanFull(),
                    Textarea::make('internal_notes')
                        ->label('ملاحظات داخلية للورشة')
                        ->rows(2)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),

            Section::make('بنود الصيانة وقطع الغيار')
                ->description('اختيار خدمة أو قطعة غيار يملأ السعر الأصلي ونسبة المكان ونسبة الصيانة تلقائياً. تُخصم قطع الغيار من المخزون تلقائياً عند جاهزية أو تسليم الأمر.')
                ->schema([
                    Repeater::make('items')
                        ->relationship('items')
                        ->label('البنود')
                        ->addActionLabel('إضافة خدمة أو قطعة غيار')
                        ->schema([
                            Select::make('item_type')
                                ->label('النوع')
                                ->options([
                                    'service' => 'خدمة صيانة',
                                    'part' => 'قطعة غيار من المخزن',
                                    'consumables' => 'نثريات ومستهلكات ورشة',
                                    'custom' => 'مصنعية / بند مخصص',
                                ])
                                ->default('service')
                                ->live()
                                ->required(),
                            Select::make('service_id')
                                ->label('اختر الخدمة')
                                ->options(fn () => Service::where('is_active', true)->orderBy('sort')->pluck('name', 'id')->toArray())
                                ->searchable()
                                ->visible(fn ($get) => $get('item_type') === 'service')
                                ->live()
                                ->afterStateUpdated(function ($state, $set) {
                                    if (!$state) {
                                        return;
                                    }
                                    $service = Service::find($state);
                                    if ($service) {
                                        $b = $service->getPricingBreakdown();
                                        $set('title', $service->name);
                                        $set('original_unit_price', $b['original']);
                                        $set('place_share_unit', $b['place_share']);
                                        $set('maintenance_share_unit', $b['maintenance_share']);
                                        $set('unit_price', $b['final_price']);
                                    }
                                }),
                            Select::make('product_id')
                                ->label('اختر قطعة الغيار')
                                ->options(fn () => Product::where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->name} (مخزون: {$p->stock})"])->toArray())
                                ->searchable()
                                ->visible(fn ($get) => $get('item_type') === 'part')
                                ->live()
                                ->afterStateUpdated(function ($state, $set) {
                                    if (!$state) {
                                        return;
                                    }
                                    $product = Product::find($state);
                                    if ($product) {
                                        $b = $product->getPricingBreakdown();
                                        $set('title', $product->name);
                                        $set('original_unit_price', $b['original']);
                                        $set('place_share_unit', $b['place_share']);
                                        $set('maintenance_share_unit', $b['maintenance_share']);
                                        $set('unit_price', $b['final_price']);
                                    }
                                }),
                            TextInput::make('title')
                                ->label('الوصف / الاسم')
                                ->required()
                                ->maxLength(255),
                            TextInput::make('qty')
                                ->label('الكمية')
                                ->numeric()
                                ->minValue(1)
                                ->default(1)
                                ->required(),
                            TextInput::make('original_unit_price')
                                ->label('السعر الأصلي')
                                ->numeric()
                                ->minValue(0)
                                ->step('0.01')
                                ->default(0),
                            TextInput::make('place_share_unit')
                                ->label('حصة المكان')
                                ->numeric()
                                ->minValue(0)
                                ->step('0.01')
                                ->default(0),
                            TextInput::make('maintenance_share_unit')
                                ->label('حصة الصيانة')
                                ->numeric()
                                ->minValue(0)
                                ->step('0.01')
                                ->default(0),
                            TextInput::make('unit_price')
                                ->label('سعر الوحدة للعميل')
                                ->numeric()
                                ->minValue(0)
                                ->step('0.01')
                                ->default(0)
                                ->required(),
                        ])
                        ->columns(4)
                        ->collapsible()
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),

            Section::make('الحساب والتحصيل (مربوط تلقائياً بالخزينة)')
                ->schema([
                    TextInput::make('discount')
                        ->label('خصم (ج.م)')
                        ->numeric()
                        ->minValue(0)
                        ->default(0),
                    Select::make('payment_status')
                        ->label('حالة الدفع')
                        ->options(WorkOrder::PAYMENT_STATUS_LABELS)
                        ->default('unpaid')
                        ->required(),
                    TextInput::make('paid_amount')
                        ->label('المبلغ المحصّل (ج.م)')
                        ->numeric()
                        ->minValue(0)
                        ->step('0.01')
                        ->default(0)
                        ->helperText('عند اختيار "مدفوع بالكامل" يُحتسب الإجمالي تلقائياً ويُسجّل في الخزينة'),
                    Select::make('payment_method')
                        ->label('طريقة الدفع')
                        ->options([
                            'cash' => 'كاش (نقدي)',
                            'vodafone_cash' => 'فودافون كاش',
                            'instapay' => 'إنستاباي',
                            'card' => 'بطاقة بنكية',
                        ])
                        ->default('cash')
                        ->required(),
                ])
                ->columns(4)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label('رقم الأمر')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->weight('bold'),
                TextColumn::make('source')
                    ->label('المصدر')
                    ->badge()
                    ->color(fn (string $state) => $state === 'booking' ? 'info' : 'gray')
                    ->formatStateUsing(fn (string $state) => $state === 'booking' ? 'حجز أونلاين' : 'زيارة مباشرة'),
                TextColumn::make('customer_name')
                    ->label('العميل')
                    ->searchable()
                    ->description(fn (WorkOrder $record) => $record->customer_phone),
                TextColumn::make('bike_model')
                    ->label('الموتوسيكل')
                    ->searchable()
                    ->description(fn (WorkOrder $record) => $record->bike_plate),
                TextColumn::make('technician.name')
                    ->label('الفني')
                    ->placeholder('غير معيّن')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('المرحلة')
                    ->badge()
                    ->color(fn (string $state) => WorkOrder::STATUS_COLORS[$state] ?? 'gray')
                    ->formatStateUsing(fn (string $state) => WorkOrder::STATUS_LABELS[$state] ?? $state),
                TextColumn::make('total')
                    ->label('الإجمالي')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0) . ' ج.م')
                    ->description(fn (WorkOrder $record) => sprintf(
                        'مكان: %s | صيانة: %s',
                        number_format((float) $record->place_share_total, 0),
                        number_format((float) $record->maintenance_share_total, 0)
                    ))
                    ->sortable(),
                TextColumn::make('payment_status')
                    ->label('الدفع')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'paid' => 'success',
                        'partial' => 'warning',
                        default => 'danger',
                    })
                    ->formatStateUsing(fn (string $state) => WorkOrder::PAYMENT_STATUS_LABELS[$state] ?? $state),
                TextColumn::make('created_at')
                    ->label('تاريخ الفتح')
                    ->dateTime('Y-m-d H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('المرحلة')
                    ->options(WorkOrder::STATUS_LABELS),
                SelectFilter::make('payment_status')
                    ->label('حالة الدفع')
                    ->options(WorkOrder::PAYMENT_STATUS_LABELS),
                SelectFilter::make('technician_id')
                    ->label('الفني')
                    ->relationship('technician', 'name'),
                SelectFilter::make('source')
                    ->label('المصدر')
                    ->options([
                        'booking' => 'حجز أونلاين',
                        'walk_in' => 'زيارة مباشرة',
                    ]),
            ])
            ->recordActions([
                Action::make('updateStage')
                    ->label('تحديث المرحلة')
                    ->icon('heroicon-o-arrow-path')
                    ->color('info')
                    ->form([
                        Select::make('status')
                            ->label('مرحلة الصيانة')
                            ->options(WorkOrder::STATUS_LABELS)
                            ->default(fn (WorkOrder $record) => $record->status)
                            ->required(),
                        Select::make('technician_id')
                            ->label('الفني المسؤول')
                            ->options(fn () => Technician::where('is_active', true)->pluck('name', 'id')->toArray())
                            ->default(fn (WorkOrder $record) => $record->technician_id),
                        Textarea::make('diagnosis')
                            ->label('ملاحظة الفحص / التحديث للعميل')
                            ->default(fn (WorkOrder $record) => $record->diagnosis)
                            ->rows(2),
                    ])
                    ->action(function (WorkOrder $record, array $data): void {
                        $record->update([
                            'status' => $data['status'],
                            'technician_id' => $data['technician_id'],
                            'diagnosis' => $data['diagnosis'],
                        ]);

                        Notification::make()
                            ->title('تم تحديث مرحلة أمر الشغل #' . $record->number)
                            ->success()
                            ->send();
                    }),
                Action::make('collectPayment')
                    ->label('تحصيل')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (WorkOrder $record) => $record->payment_status !== 'paid' && $record->status !== 'cancelled')
                    ->form([
                        Select::make('payment_status')
                            ->label('حالة الدفع')
                            ->options([
                                'paid' => 'مدفوع بالكامل',
                                'partial' => 'مدفوع جزئياً',
                            ])
                            ->default('paid')
                            ->required(),
                        TextInput::make('paid_amount')
                            ->label('المبلغ المحصّل (ج.م)')
                            ->numeric()
                            ->default(fn (WorkOrder $record) => (float) $record->total)
                            ->required(),
                        Select::make('payment_method')
                            ->label('طريقة الدفع')
                            ->options([
                                'cash' => 'كاش (نقدي)',
                                'vodafone_cash' => 'فودافون كاش',
                                'instapay' => 'إنستاباي',
                                'card' => 'بطاقة بنكية',
                            ])
                            ->default(fn (WorkOrder $record) => $record->payment_method ?: 'cash')
                            ->required(),
                    ])
                    ->action(function (WorkOrder $record, array $data): void {
                        $record->update([
                            'payment_status' => $data['payment_status'],
                            'paid_amount' => $data['paid_amount'],
                            'payment_method' => $data['payment_method'],
                        ]);

                        Notification::make()
                            ->title('تم تحصيل المبلغ وتسجيله في الخزينة تلقائياً')
                            ->success()
                            ->send();
                    }),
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
            'index' => ListWorkOrders::route('/'),
            'create' => CreateWorkOrder::route('/create'),
            'edit' => EditWorkOrder::route('/{record}/edit'),
        ];
    }
}
