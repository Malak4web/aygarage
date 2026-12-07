<?php

namespace App\Filament\Resources\Bookings\Schemas;

use App\Models\BikeModel;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserBike;
use App\Support\BookingSchedule;
use App\Support\Phone;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;

class BookingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات العميل والموتوسيكل')
                    ->schema([
                        TextInput::make('number')
                            ->label('رقم الحجز')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('يُولّد تلقائياً (BK-XXXX)'),
                        Select::make('user_id')
                            ->label('العميل (اختر موجود أو أنشئ حساب جديد)')
                            ->relationship('user', 'name')
                            ->searchable(['name', 'phone'])
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, $set) {
                                if (!$state) {
                                    return;
                                }
                                $user = User::with('bikes')->find($state);
                                if ($user) {
                                    $set('phone', $user->phone);
                                    $firstBike = $user->bikes->first();
                                    if ($firstBike) {
                                        $set('user_bike_id', $firstBike->id);
                                        $set('odometer', $firstBike->odometer);
                                    }
                                }
                            })
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->label('اسم العميل')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('phone')
                                    ->label('رقم الهاتف (مثال: 01012345678)')
                                    ->tel()
                                    ->required()
                                    ->maxLength(30),
                                TextInput::make('password')
                                    ->label('كلمة مرور مؤقتة')
                                    ->default('123456')
                                    ->required()
                                    ->minLength(6),
                            ])
                            ->createOptionUsing(function (array $data): int {
                                $phone = Phone::normalize($data['phone']);
                                $existing = User::where('phone', $phone)->first();
                                if ($existing) {
                                    return $existing->id;
                                }

                                $user = User::create([
                                    'name' => trim($data['name']),
                                    'phone' => $phone,
                                    'email' => $phone . '@aygarage.local',
                                    'password' => Hash::make($data['password'] ?: '123456'),
                                    'role' => 'customer',
                                ]);

                                return $user->id;
                            })
                            ->required(),
                        TextInput::make('phone')
                            ->label('هاتف التواصل')
                            ->tel()
                            ->maxLength(50),
                        Select::make('user_bike_id')
                            ->label('موتوسيكل العميل (اختر أو سجّل موتوسيكل جديد)')
                            ->options(function ($get) {
                                $userId = $get('user_id');
                                if (!$userId) {
                                    return [];
                                }

                                return UserBike::where('user_id', $userId)
                                    ->get()
                                    ->mapWithKeys(fn ($b) => [$b->id => ($b->plate ? $b->plate . ' · ' : '') . ($b->model_name ?: $b->bike_model_code)])
                                    ->toArray();
                            })
                            ->createOptionForm([
                                Select::make('bike_model_code')
                                    ->label('الموديل')
                                    ->options(fn () => BikeModel::pluck('name', 'code')->toArray() ?: ['ZT350-T' => 'Zontes ZT350-T', 'ZT350-D' => 'Zontes ZT350-D', 'ZT350-E' => 'Zontes ZT350-E'])
                                    ->searchable()
                                    ->required(),
                                TextInput::make('year')
                                    ->label('سنة الصنع')
                                    ->numeric()
                                    ->default((int) date('Y'))
                                    ->required(),
                                TextInput::make('plate')
                                    ->label('رقم اللوحة')
                                    ->required()
                                    ->maxLength(60),
                                TextInput::make('odometer')
                                    ->label('قراءة العداد (كم)')
                                    ->numeric()
                                    ->default(0),
                            ])
                            ->createOptionUsing(function (array $data, $get): ?int {
                                $userId = $get('user_id');
                                if (!$userId) {
                                    return null;
                                }
                                $model = BikeModel::where('code', $data['bike_model_code'])->first();
                                $bike = UserBike::create([
                                    'user_id' => $userId,
                                    'bike_model_code' => $data['bike_model_code'],
                                    'model_name' => $model?->name ?? ('Zontes ' . $data['bike_model_code']),
                                    'year' => (int) ($data['year'] ?? date('Y')),
                                    'plate' => trim($data['plate']),
                                    'odometer' => (int) ($data['odometer'] ?? 0),
                                ]);

                                return $bike->id;
                            })
                            ->helperText('اختر العميل أولاً لتظهر موتوسيكلاته أو أضف موتوسيكل جديد له'),
                        TextInput::make('custom_model')
                            ->label('أو موديل آخر غير مسجل')
                            ->maxLength(255),
                        TextInput::make('odometer')
                            ->label('قراءة العداد الحالية (كم)')
                            ->numeric(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('تفاصيل الموعد والخدمة')
                    ->schema([
                        Select::make('service_id')
                            ->label('الخدمة المطلوبة')
                            ->relationship('service', 'name')
                            ->live()
                            ->afterStateUpdated(function ($state, $set) {
                                if ($state) {
                                    $price = Service::find($state)?->price;
                                    if ($price !== null) {
                                        $set('price_snapshot', $price);
                                    }
                                }
                            })
                            ->required(),
                        TextInput::make('price_snapshot')
                            ->label('السعر التقديري (ج.م)')
                            ->numeric(),
                        DatePicker::make('date')
                            ->label('تاريخ الميعاد')
                            ->required()
                            ->native(false),
                        Select::make('time')
                            ->label('توقيت الميعاد')
                            ->options(fn () => BookingSchedule::getOptions())
                            ->required(),
                        Select::make('status')
                            ->label('حالة الحجز')
                            ->options([
                                'pending' => 'جاري التأكيد',
                                'confirmed' => 'مؤكد',
                                'done' => 'تم ومكتمل',
                                'cancelled' => 'ملغي',
                            ])
                            ->default('confirmed')
                            ->required(),
                        Textarea::make('notes')
                            ->label('ملاحظات الصيانة / العميل')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('عربون جدية الحجز (فودافون كاش / إنستاباي)')
                    ->schema([
                        TextInput::make('deposit_amount')
                            ->label('قيمة العربون (ج.م)')
                            ->numeric()
                            ->minValue(0)
                            ->default(fn () => (int) Setting::get('booking_deposit_amount', 0)),
                        Select::make('deposit_method')
                            ->label('طريقة دفع العربون')
                            ->options([
                                'vodafone_cash' => 'فودافون كاش',
                                'instapay' => 'إنستاباي',
                                'cash' => 'كاش في الجراج',
                            ]),
                        Select::make('deposit_status')
                            ->label('حالة العربون')
                            ->options([
                                'none' => 'بدون عربون',
                                'pending' => 'قيد مراجعة الإيصال',
                                'verified' => 'تم تأكيد العربون',
                                'rejected' => 'مرفوض',
                            ])
                            ->default('none'),
                        FileUpload::make('deposit_receipt')
                            ->label('صورة إيصال التحويل')
                            ->disk('public')
                            ->directory('booking-receipts')
                            ->image()
                            ->openable()
                            ->downloadable()
                            ->columnSpanFull(),
                    ])
                    ->columns(3)
                    ->collapsible()
                    ->columnSpanFull(),
            ]);
    }
}
