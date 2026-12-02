<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Services\BostaService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('send_to_bosta')
                ->label('إرسال لبوسطة')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('primary')
                ->visible(fn (Order $record) => $record->delivery_method === 'home' && (empty($record->bosta_delivery_id) || $record->bosta_state === 'Terminated'))
                ->form([
                    Select::make('packageType')
                        ->label('حجم الطرد')
                        ->options([
                            'SMALL' => 'صغير (SMALL)',
                            'MEDIUM' => 'متوسط (MEDIUM)',
                            'LARGE' => 'كبير (LARGE)',
                            'Light Bulky' => 'ضخم خفيف',
                            'Heavy Bulky' => 'ضخم ثقيل',
                        ])
                        ->default('SMALL')
                        ->required(),
                    TextInput::make('notes')
                        ->label('ملاحظات للمندوب (اختياري)'),
                ])
                ->action(function (Order $record, array $data, BostaService $bosta) {
                    try {
                        $bosta->createDelivery($record, $data);
                        $record->refresh();
                        Notification::make()
                            ->title("تم إرسال الطلب لبوسطة (رقم التتبع: {$record->bosta_tracking_number})")
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('فشل الإرسال لبوسطة')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('print_awb')
                ->label('طباعة البوليصة (AWB)')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn (Order $record) => ! empty($record->bosta_delivery_id))
                ->url(fn (Order $record) => route('admin.bosta.awb', $record))
                ->openUrlInNewTab(),

            Action::make('refresh_bosta_tracking')
                ->label('تحديث التتبع')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('info')
                ->visible(fn (Order $record) => ! empty($record->bosta_tracking_number))
                ->action(function (Order $record, BostaService $bosta) {
                    try {
                        $bosta->trackDelivery($record);
                        $record->refresh();
                        Notification::make()
                            ->title('تم تحديث حالة الشحنة: ' . BostaService::translateState($record->bosta_state))
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('تعذر تحديث التتبع')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('terminate_bosta')
                ->label('إلغاء شحنة بوسطة')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (Order $record) => ! empty($record->bosta_delivery_id) && ! in_array($record->bosta_state, ['Delivered', 'Terminated'], true))
                ->action(function (Order $record, BostaService $bosta) {
                    try {
                        $bosta->terminateDelivery($record);
                        Notification::make()
                            ->title('تم إلغاء الشحنة في بوسطة')
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('فشل إلغاء الشحنة')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    /**
     * Save the order and its stock change (cancel / re-activate) in one
     * transaction, with the order row locked so two admins can't both
     * apply the same status change.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return DB::transaction(function () use ($record, $data) {
                $fresh = Order::whereKey($record->getKey())->lockForUpdate()->firstOrFail();
                $record->setRawAttributes($fresh->getAttributes(), true);

                return parent::handleRecordUpdate($record, $data);
            });
        } catch (ValidationException $e) {
            // The model reports stock problems under "status"; show them on the form field.
            $messages = [];
            foreach ($e->errors() as $key => $errors) {
                $messages[str_starts_with($key, 'data.') ? $key : "data.{$key}"] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }
}
