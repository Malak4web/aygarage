<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Services\BostaService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('request_bosta_pickup')
                ->label('طلب مندوب استلام (Bosta Pickup)')
                ->icon(Heroicon::OutlinedTruck)
                ->color('primary')
                ->visible(fn (BostaService $bosta) => $bosta->isConfigured())
                ->form(function (BostaService $bosta) {
                    $locations = $bosta->getPickupLocations();
                    $locOptions = [];
                    foreach ($locations as $loc) {
                        $id = $loc['_id'] ?? $loc['id'] ?? null;
                        if ($id) {
                            $locOptions[$id] = ($loc['locationName'] ?? $loc['firstLine'] ?? 'فرع') . ' - ' . ($loc['city']['name'] ?? '');
                        }
                    }

                    $pendingCount = max(1, Order::whereNotNull('bosta_delivery_id')
                        ->whereIn('bosta_state', ['Pickup requested', 'Created'])
                        ->count());

                    return [
                        Select::make('pickupAddressId')
                            ->label('موقع الاستلام في بوسطة (اختياري)')
                            ->options($locOptions)
                            ->visible(! empty($locOptions)),
                        DatePicker::make('scheduledDate')
                            ->label('تاريخ الاستلام')
                            ->default(now()->format('Y-m-d'))
                            ->minDate(now()->format('Y-m-d'))
                            ->native(false)
                            ->required(),
                        Select::make('scheduledTimeSlot')
                            ->label('الفترة الزمنية')
                            ->options([
                                '10:00-13:00' => '10 صباحاً - 1 ظهراً',
                                '13:00-16:00' => '1 ظهراً - 4 عصراً',
                                '16:00-19:00' => '4 عصراً - 7 مساءً',
                            ])
                            ->default('13:00-16:00')
                            ->required(),
                        TextInput::make('numberOfPackages')
                            ->label('عدد الطرود')
                            ->numeric()
                            ->minValue(1)
                            ->default($pendingCount)
                            ->required(),
                        TextInput::make('notes')
                            ->label('ملاحظات للمندوب (اختياري)'),
                    ];
                })
                ->action(function (array $data, BostaService $bosta) {
                    try {
                        $bosta->createPickup($data);
                        Notification::make()
                            ->title('تم إرسال طلب مندوب الاستلام لبوسطة بنجاح')
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('فشل طلب المندوب')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            CreateAction::make(),
        ];
    }
}
