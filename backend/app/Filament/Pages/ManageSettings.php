<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\BostaService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $title = 'إعدادات المتجر والجراج';

    protected static ?string $navigationLabel = 'الإعدادات العامة';

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.pages.manage-settings';

    public ?array $data = [];

    public static function getNavigationGroup(): ?string
    {
        return 'الإعدادات';
    }

    public function mount(): void
    {
        $settings = Setting::all()->pluck('value', 'key')->toArray();

        // Ensure array structures for repeaters
        if (isset($settings['booking_slots']) && is_string($settings['booking_slots'])) {
            $settings['booking_slots'] = json_decode($settings['booking_slots'], true) ?: [];
        }
        if (isset($settings['governorates']) && is_string($settings['governorates'])) {
            $settings['governorates'] = json_decode($settings['governorates'], true) ?: [];
        }
        if (isset($settings['payment_methods']) && is_string($settings['payment_methods'])) {
            $settings['payment_methods'] = json_decode($settings['payment_methods'], true) ?: [];
        }

        // Phone numbers must be strings to avoid losing leading 0
        if (isset($settings['phone'])) {
            $settings['phone'] = (string) $settings['phone'];
        }
        if (isset($settings['whatsapp'])) {
            $settings['whatsapp'] = (string) $settings['whatsapp'];
        }

        $settings['booking_days_ahead'] = $settings['booking_days_ahead'] ?? 30;
        $settings['booking_start_time'] = (string) ($settings['booking_start_time'] ?? '11:00');
        $settings['booking_end_time'] = (string) ($settings['booking_end_time'] ?? '20:00');
        $settings['booking_slot_duration'] = (int) ($settings['booking_slot_duration'] ?? 60);
        $settings['booking_deposit_enabled'] = filter_var($settings['booking_deposit_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $settings['booking_deposit_amount'] = (int) ($settings['booking_deposit_amount'] ?? 100);
        $settings['vodafone_cash_number'] = (string) ($settings['vodafone_cash_number'] ?? ($settings['booking_vodafone_cash_number'] ?? ($settings['phone'] ?? '')));
        $settings['instapay_address'] = (string) ($settings['instapay_address'] ?? ($settings['booking_instapay_address'] ?? ''));
        $settings['booking_vodafone_cash_number'] = (string) ($settings['booking_vodafone_cash_number'] ?? ($settings['vodafone_cash_number'] ?? ($settings['phone'] ?? '')));
        $settings['booking_instapay_address'] = (string) ($settings['booking_instapay_address'] ?? ($settings['instapay_address'] ?? ''));
        $settings['booking_cancel_before_hours'] = (int) ($settings['booking_cancel_before_hours'] ?? 2);
        $settings['booking_refund_disclaimer'] = (string) ($settings['booking_refund_disclaimer'] ?? 'يمكن إلغاء الحجز واسترداد عربون جدية الحجز قبل الموعد بمدة لا تقل عن {hours} ساعة. في حالة الدخول في آخر {hours} ساعة قبل الموعد أو عدم الحضور لا يمكن إلغاء الحجز أو استرداد العربون.');
        $settings['bosta_enabled'] = filter_var($settings['bosta_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $settings['bosta_auto_dispatch'] = filter_var($settings['bosta_auto_dispatch'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $settings['bosta_env'] = $settings['bosta_env'] ?? 'production';
        $settings['bosta_default_package_type'] = $settings['bosta_default_package_type'] ?? 'SMALL';

        $this->form->fill($settings);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make('SettingsTabs')
                    ->tabs([
                        Tab::make('بيانات المتجر')
                            ->icon(Heroicon::OutlinedBuildingStorefront)
                            ->schema([
                                TextInput::make('store_name')
                                    ->label('اسم المتجر (بالعربية)')
                                    ->required(),
                                TextInput::make('store_name_en')
                                    ->label('اسم المتجر (بالإنجليزية)'),
                                TextInput::make('tagline')
                                    ->label('شعار المتجر (Tagline)'),
                                TextInput::make('phone')
                                    ->label('رقم هاتف المتجر')
                                    ->tel()
                                    ->required()
                                    ->helperText('يُحفظ كنص ولا يفقد الصفر في البداية'),
                                TextInput::make('whatsapp')
                                    ->label('رقم الواتساب الموحد')
                                    ->tel()
                                    ->required()
                                    ->placeholder('مثال: 01012345678 أو 201012345678')
                                    ->helperText('الرقم الموحد لزر الواتساب في المنتجات بدون سعر وخدمة العملاء (يُحفظ كنص ولا يفقد الصفر)'),
                                TextInput::make('announcement')
                                    ->label('شريط الإعلانات أعلى الموقع')
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tab::make('الشحن والتوصيل')
                            ->icon(Heroicon::OutlinedTruck)
                            ->schema([
                                TextInput::make('delivery_fee')
                                    ->label('سعر التوصيل الأساسي (ج.م)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->required(),
                                TextInput::make('free_delivery_threshold')
                                    ->label('الحد الأدنى للشحن المجاني (ج.م)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->required(),
                                TextInput::make('delivery_days_count')
                                    ->label('عدد أيام التوصيل (رقم)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->required(),
                                TextInput::make('delivery_estimate_days')
                                    ->label('نص مدة التوصيل التقديرية')
                                    ->placeholder('مثال: 2-3 أيام عمل'),
                            ])
                            ->columns(2),

                        Tab::make('حجوزات الصيانة')
                            ->icon(Heroicon::OutlinedCalendarDays)
                            ->schema([
                                TextInput::make('booking_start_time')
                                    ->label('بداية مواعيد العمل اليومية (24h)')
                                    ->placeholder('10:00')
                                    ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                                    ->validationMessages(['regex' => 'اكتب الوقت بالشكل 10:00'])
                                    ->default('11:00')
                                    ->required(),
                                TextInput::make('booking_end_time')
                                    ->label('نهاية مواعيد العمل اليومية (24h)')
                                    ->placeholder('20:00')
                                    ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                                    ->validationMessages(['regex' => 'اكتب الوقت بالشكل 20:00'])
                                    ->default('20:00')
                                    ->required(),
                                Select::make('booking_slot_duration')
                                    ->label('مدة السلوت (الموعد الواحد)')
                                    ->options([
                                        30 => '30 دقيقة',
                                        45 => '45 دقيقة',
                                        60 => 'ساعة (60 دقيقة)',
                                        90 => 'ساعة ونصف (90 دقيقة)',
                                        120 => 'ساعتين (120 دقيقة)',
                                    ])
                                    ->default(60)
                                    ->required(),
                                TextInput::make('booking_capacity_per_slot')
                                    ->label('عدد الأشخاص في السلوت الواحد')
                                    ->numeric()
                                    ->minValue(1)
                                    ->required(),
                                TextInput::make('booking_days_ahead')
                                    ->label('الحد الأقصى لأيام الحجز المسبق')
                                    ->numeric()
                                    ->minValue(1)
                                    ->default(30)
                                    ->required(),
                                Toggle::make('booking_deposit_enabled')
                                    ->label('تفعيل عربون جدية الحجز (فودافون كاش / إنستاباي)')
                                    ->helperText('عند التفعيل، يُطلب من العميل تحويل مبلغ جدية الحجز ورفع صورة الإيصال عند الحجز')
                                    ->live()
                                    ->default(false),
                                TextInput::make('booking_deposit_amount')
                                    ->label('قيمة عربون جدية الحجز (ج.م)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(100)
                                    ->suffix('ج.م')
                                    ->visible(fn ($get) => (bool) $get('booking_deposit_enabled')),
                                TextInput::make('booking_vodafone_cash_number')
                                    ->label('رقم فودافون كاش لاستلام العربون')
                                    ->tel()
                                    ->placeholder('مثال: 010XXXXXXXX')
                                    ->visible(fn ($get) => (bool) $get('booking_deposit_enabled')),
                                TextInput::make('booking_instapay_address')
                                    ->label('حساب / رقم إنستاباي لاستلام العربون')
                                    ->placeholder('مثال: aygarage@instapay أو 010XXXXXXXX')
                                    ->visible(fn ($get) => (bool) $get('booking_deposit_enabled')),
                                TextInput::make('booking_cancel_before_hours')
                                    ->label('الحد الأدنى لإلغاء الحجز واسترداد العربون (بالساعات قبل الموعد)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(168)
                                    ->default(2)
                                    ->suffix('ساعة')
                                    ->helperText('مثلاً: لو حددت 1 ساعة، فبمجرد دخول آخر ساعة قبل موعد الحجز لا يمكن للعميل الإلغاء أو الاسترداد. (0 = يسمح في أي وقت قبل الموعد)'),
                                Textarea::make('booking_refund_disclaimer')
                                    ->label('تنبيه / سياسة استرداد عربون الحجز (يظهر للعميل عند الدفع)')
                                    ->rows(3)
                                    ->helperText('يمكنك استخدام {hours} ليتم استبدالها تلقائياً بعدد الساعات المحدد أعلاه')
                                    ->columnSpanFull(),
                                Repeater::make('booking_slots')
                                    ->label('مواعيد مغلقة / استراحات مخصصة (اختياري)')
                                    ->helperText('المواعيد تتولد تلقائياً من وقت البداية والنهاية ومدة السلوت أعلاه، ويمكنك هنا تحديد مواعيد استراحة مغلقة')
                                    ->schema([
                                        TextInput::make('time')
                                            ->label('التوقيت (24h مثل 13:00)')
                                            ->required()
                                            ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                                            ->validationMessages(['regex' => 'اكتب الوقت بالشكل 13:00'])
                                            ->distinct(),
                                        TextInput::make('label')
                                            ->label('الاسم الظاهر (مثل 1:00 م)')
                                            ->required(),
                                        Toggle::make('off')
                                            ->label('مغلق / استراحة')
                                            ->default(false),
                                    ])
                                    ->columns(3)
                                    ->collapsible()
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tab::make('المحافظات ومناطق الشحن')
                            ->icon(Heroicon::OutlinedMapPin)
                            ->schema([
                                Repeater::make('governorates')
                                    ->label('المحافظات والمناطق التابعة')
                                    ->schema([
                                        TextInput::make('name')
                                            ->label('اسم المحافظة')
                                            ->required(),
                                        TextInput::make('delivery_fee')
                                            ->label('سعر التوصيل للمحافظة (ج.م - اختياري)')
                                            ->numeric()
                                            ->minValue(0)
                                            ->placeholder('يستخدم السعر الأساسي لو فارغ'),
                                        TagsInput::make('areas')
                                            ->label('المناطق المتاحة للتوصيل')
                                            ->placeholder('اكتب اسم المنطقة واضغط Enter')
                                            ->required()
                                            ->columnSpanFull(),
                                    ])
                                    ->columns(2)
                                    ->minItems(1)
                                    ->collapsible()
                                    ->columnSpanFull(),
                            ]),

                        Tab::make('طرق الدفع')
                            ->icon(Heroicon::OutlinedCreditCard)
                            ->schema([
                                TextInput::make('vodafone_cash_number')
                                    ->label('رقم فودافون كاش')
                                    ->tel()
                                    ->placeholder('مثال: 010XXXXXXXX')
                                    ->helperText('الرقم اللي بيظهر للعميل للتحويل عند اختيار الدفع بفودافون كاش'),
                                TextInput::make('instapay_address')
                                    ->label('رقم / حساب إنستاباي')
                                    ->placeholder('مثال: aygarage@instapay أو 010XXXXXXXX')
                                    ->helperText('الحساب أو الرقم اللي بيظهر للعميل للتحويل عند اختيار الدفع بإنستاباي'),
                                Repeater::make('payment_methods')
                                    ->label('طرق الدفع المتاحة في المتجر')
                                    ->schema([
                                        \Filament\Forms\Components\Select::make('id')
                                            ->label('الطريقة')
                                            ->options([
                                                'cod' => 'كاش عند الاستلام (توصيل)',
                                                'pickup' => 'الدفع في الجراج (استلام)',
                                                'vodafone_cash' => 'فودافون كاش',
                                                'instapay' => 'إنستاباي',
                                            ])
                                            ->distinct()
                                            ->required(),
                                        TextInput::make('title')
                                            ->label('اسم الطريقة الظاهر')
                                            ->required(),
                                        TextInput::make('desc')
                                            ->label('الوصف التوضيحي للعميل')
                                            ->required(),
                                    ])
                                    ->columns(3)
                                    ->minItems(1)
                                    ->maxItems(4)
                                    ->collapsible()
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        Tab::make('إعدادات أخرى')
                            ->icon(Heroicon::OutlinedSparkles)
                            ->schema([
                                TextInput::make('return_days')
                                    ->label('فترة الاسترجاع (أيام)')
                                    ->numeric(),
                                TextInput::make('return_policy_note')
                                    ->label('ملاحظة سياسة الاسترجاع'),
                                TextInput::make('hero_kit_price')
                                    ->label('سعر باقة Hero Kit للصيانة (ج.م)')
                                    ->numeric(),
                                TextInput::make('hero_kit_discount')
                                    ->label('نسبة خصم باقة الصيانة'),
                                TextInput::make('total_inspected_bikes')
                                    ->label('عدد الموتوسيكلات المفحوصة (عداد الثقة)')
                                    ->numeric(),
                            ])
                            ->columns(2),

                        Tab::make('شحن بوسطة (Bosta)')
                            ->icon(Heroicon::OutlinedPaperAirplane)
                            ->schema([
                                Toggle::make('bosta_enabled')
                                    ->label('تفعيل الربط مع شركة بوسطة')
                                    ->default(false),
                                Toggle::make('bosta_auto_dispatch')
                                    ->label('إرسال الطلبات لبوسطة تلقائياً فور إنشائها')
                                    ->helperText('يفضل تركها مغلقة وإرسال الطلب يدوياً بعد التأكيد الهاتفي')
                                    ->default(false),
                                Select::make('bosta_env')
                                    ->label('بيئة التشغيل')
                                    ->options([
                                        'production' => 'الإنتاج الحقيقي (Production)',
                                        'staging' => 'بيئة التجربة (Staging)',
                                    ])
                                    ->default('production')
                                    ->required(),
                                Select::make('bosta_default_package_type')
                                    ->label('حجم الطرد الافتراضي')
                                    ->options([
                                        'SMALL' => 'صغير (SMALL)',
                                        'MEDIUM' => 'متوسط (MEDIUM)',
                                        'LARGE' => 'كبير (LARGE)',
                                        'Light Bulky' => 'ضخم خفيف (Light Bulky)',
                                        'Heavy Bulky' => 'ضخم ثقيل (Heavy Bulky)',
                                    ])
                                    ->default('SMALL'),
                                TextInput::make('bosta_api_key')
                                    ->label('مفتاح بوسطة (API Key)')
                                    ->password()
                                    ->revealable()
                                    ->helperText('من لوحة تحكم بوسطة ← Settings ← API Integration'),
                                TextInput::make('bosta_webhook_secret')
                                    ->label('كود تأمين الـ Webhook (اختياري)')
                                    ->password()
                                    ->revealable()
                                    ->helperText('رابط الـ Webhook: ' . url('/api/webhooks/bosta')),
                                TextInput::make('bosta_pickup_city_id')
                                    ->label('كود محافظة الاستلام (اختياري)')
                                    ->placeholder('مثال: EG-01 للقاهرة'),
                                TextInput::make('bosta_pickup_zone')
                                    ->label('منطقة الاستلام (اختياري)')
                                    ->placeholder('مثال: مصر القديمة'),
                                TextInput::make('bosta_pickup_address')
                                    ->label('عنوان استلام المندوب من الجراج (اختياري)')
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync_bosta')
                ->label('مزامنة مناطق بوسطة')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->action(function (BostaService $bosta) {
                    if (! $bosta->isConfigured()) {
                        Notification::make()
                            ->title('فعّل بوسطة وأدخل الـ API Key واحفظ الإعدادات أولاً')
                            ->warning()
                            ->send();
                        return;
                    }

                    $result = $bosta->syncLocations();
                    Notification::make()
                        ->title("تمت المزامنة: {$result['cities_count']} محافظة و {$result['districts_count']} منطقة")
                        ->success()
                        ->send();
                }),
            Action::make('save')
                ->label('حفظ جميع الإعدادات')
                ->action('save')
                ->color('primary'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        // Type each field correctly before saving
        foreach ($data as $key => $val) {
            // Strings: phone, whatsapp must remain pure strings
            if (in_array($key, ['phone', 'whatsapp', 'store_name', 'store_name_en', 'tagline', 'announcement', 'delivery_estimate_days', 'return_policy_note', 'hero_kit_discount', 'booking_start_time', 'booking_end_time', 'vodafone_cash_number', 'instapay_address', 'booking_vodafone_cash_number', 'booking_instapay_address', 'booking_refund_disclaimer', 'bosta_env', 'bosta_default_package_type', 'bosta_api_key', 'bosta_webhook_secret', 'bosta_pickup_city_id', 'bosta_pickup_zone', 'bosta_pickup_address'])) {
                $typedVal = is_null($val) ? null : (string) $val;
            } elseif (in_array($key, ['bosta_enabled', 'bosta_auto_dispatch', 'booking_deposit_enabled'])) {
                $typedVal = (bool) $val;
            } elseif (in_array($key, ['delivery_fee', 'free_delivery_threshold', 'delivery_days_count', 'booking_capacity_per_slot', 'booking_days_ahead', 'booking_slot_duration', 'booking_deposit_amount', 'booking_cancel_before_hours', 'return_days', 'hero_kit_price', 'total_inspected_bikes'])) {
                $typedVal = is_numeric($val) ? (int) $val : 0;
            } elseif (is_array($val)) {
                $typedVal = array_values($val);
            } else {
                $typedVal = $val;
            }

            Setting::set($key, $typedVal);
        }

        Notification::make()
            ->title('تم حفظ وتحديث الإعدادات بنجاح')
            ->success()
            ->send();
    }
}
