<?php

namespace App\Filament\Support;

use App\Models\Concerns\HasPricingBreakdown;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

class PricingBreakdownFields
{
    public static function make(bool|\Closure $priceRequired = true, string $priceHelper = ''): Section
    {
        $recalculate = function ($get, $set): void {
            $original = $get('original_price');
            if ($original === null || $original === '') {
                return;
            }

            $breakdown = HasPricingBreakdown::calculatePricingBreakdown(
                (float) $original,
                (string) ($get('place_fee_type') ?: 'fixed'),
                (float) ($get('place_fee_value') ?: 0),
                (string) ($get('maintenance_fee_type') ?: 'fixed'),
                (float) ($get('maintenance_fee_value') ?: 0),
            );

            $set('price', (int) round($breakdown['final_price']));
        };

        return Section::make('تفاصيل التسعير (السعر الأصلي + نسبة المكان + نسبة الصيانة)')
            ->description('السعر الذي يظهر للعميل = السعر الأصلي + نسبة المكان + نسبة الصيانة (يُحسب تلقائياً ويُستخدم في تقارير الحسابات)')
            ->schema([
                TextInput::make('original_price')
                    ->label('السعر الأصلي (ج.م)')
                    ->numeric()
                    ->minValue(0)
                    ->step('0.01')
                    ->live(onBlur: true)
                    ->afterStateUpdated($recalculate)
                    ->placeholder('مثال: 1000')
                    ->helperText('سعر التكلفة / السعر الأساسي قبل إضافة نسب المكان والصيانة'),

                Select::make('place_fee_type')
                    ->label('نوع نسبة المكان')
                    ->options([
                        'fixed' => 'مبلغ ثابت (ج.م)',
                        'percent' => 'نسبة مئوية (%)',
                    ])
                    ->default('fixed')
                    ->live()
                    ->afterStateUpdated($recalculate),

                TextInput::make('place_fee_value')
                    ->label('قيمة نسبة المكان')
                    ->numeric()
                    ->minValue(0)
                    ->step('0.01')
                    ->default(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated($recalculate)
                    ->suffix(fn ($get) => $get('place_fee_type') === 'percent' ? '%' : 'ج.م'),

                Select::make('maintenance_fee_type')
                    ->label('نوع نسبة الصيانة')
                    ->options([
                        'fixed' => 'مبلغ ثابت (ج.م)',
                        'percent' => 'نسبة مئوية (%)',
                    ])
                    ->default('fixed')
                    ->live()
                    ->afterStateUpdated($recalculate),

                TextInput::make('maintenance_fee_value')
                    ->label('قيمة نسبة الصيانة')
                    ->numeric()
                    ->minValue(0)
                    ->step('0.01')
                    ->default(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated($recalculate)
                    ->suffix(fn ($get) => $get('maintenance_fee_type') === 'percent' ? '%' : 'ج.م'),

                TextInput::make('price')
                    ->label('السعر النهائي للعميل (ج.م)')
                    ->numeric()
                    ->minValue(0)
                    ->required($priceRequired)
                    ->readOnly(fn ($get) => $get('original_price') !== null && $get('original_price') !== '')
                    ->helperText(function ($get) use ($priceHelper): string {
                        $original = $get('original_price');
                        if ($original !== null && $original !== '') {
                            $b = HasPricingBreakdown::calculatePricingBreakdown(
                                (float) $original,
                                (string) ($get('place_fee_type') ?: 'fixed'),
                                (float) ($get('place_fee_value') ?: 0),
                                (string) ($get('maintenance_fee_type') ?: 'fixed'),
                                (float) ($get('maintenance_fee_value') ?: 0),
                            );

                            return sprintf(
                                'التقسيم: أصلي %s + مكان %s + صيانة %s = %s ج.م',
                                number_format($b['original'], 2),
                                number_format($b['place_share'], 2),
                                number_format($b['maintenance_share'], 2),
                                number_format(round($b['final_price']))
                            );
                        }

                        return $priceHelper ?: 'أدخل السعر الأصلي أعلاه ليُحسب السعر النهائي تلقائياً، أو أدخل السعر مباشرة';
                    }),
            ])
            ->columns(3)
            ->columnSpanFull();
    }
}
