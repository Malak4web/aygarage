<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Models\Order;
use App\Services\BostaService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label('رقم الطلب')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('العميل')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('الهاتف')
                    ->searchable(),
                TextColumn::make('total')
                    ->label('الإجمالي')
                    ->formatStateUsing(fn ($state) => number_format((int) $state) . ' ج.م')
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('delivery_method')
                    ->label('طريقة الاستلام')
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state === 'home' ? 'توصيل' : 'استلام من الجراج'),
                TextColumn::make('payment_status')
                    ->label('الدفع')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'paid' => 'success',
                        'pending' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'paid' => 'مدفوع',
                        'pending' => 'قيد الانتظار',
                        default => $state,
                    }),
                TextColumn::make('status')
                    ->label('حالة الطلب')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'new' => 'info',
                        'preparing' => 'warning',
                        'shipped' => 'primary',
                        'ready_for_pickup' => 'warning',
                        'delivered' => 'success',
                        'cancelled' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'new' => 'طلب جديد',
                        'preparing' => 'جاري التجهيز',
                        'shipped' => 'تم الشحن',
                        'ready_for_pickup' => 'جاهز للاستلام',
                        'delivered' => 'تم التسليم',
                        'cancelled' => 'ملغي',
                        default => $state,
                    }),
                TextColumn::make('bosta_tracking_number')
                    ->label('تتبع بوسطة')
                    ->placeholder('—')
                    ->copyable()
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('bosta_state')
                    ->label('حالة بوسطة')
                    ->badge()
                    ->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state ? BostaService::translateState($state) : '—')
                    ->color(fn ($state): string => match (true) {
                        ! $state => 'gray',
                        str_contains(strtolower($state), 'delivered') => 'success',
                        str_contains(strtolower($state), 'return'),
                        str_contains(strtolower($state), 'terminat'),
                        str_contains(strtolower($state), 'cancel'),
                        str_contains(strtolower($state), 'exception') => 'danger',
                        default => 'info',
                    })
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('تاريخ الطلب')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('حالة الطلب')
                    ->options([
                        'new' => 'طلب جديد',
                        'preparing' => 'جاري التجهيز',
                        'shipped' => 'تم الشحن',
                        'ready_for_pickup' => 'جاهز للاستلام',
                        'delivered' => 'تم التسليم',
                        'cancelled' => 'ملغي',
                    ]),
                SelectFilter::make('payment_status')
                    ->label('حالة الدفع')
                    ->options([
                        'pending' => 'قيد الانتظار',
                        'paid' => 'مدفوع',
                    ]),
                SelectFilter::make('delivery_method')
                    ->label('طريقة الاستلام')
                    ->options([
                        'home' => 'توصيل',
                        'pickup' => 'استلام من الجراج',
                    ]),
                Filter::make('filter_date')
                    ->form([
                        DatePicker::make('from_date')->label('من تاريخ'),
                        DatePicker::make('until_date')->label('إلى تاريخ'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from_date'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['until_date'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->recordActions([
                Action::make('send_bosta')
                    ->label('شحن ببوسطة')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('primary')
                    ->requiresConfirmation()
                    ->visible(fn (Order $record, BostaService $bosta) => $bosta->isConfigured()
                        && $record->delivery_method === 'home'
                        && $record->status !== 'cancelled'
                        && (empty($record->bosta_delivery_id) || $record->bosta_state === 'Terminated'))
                    ->action(function (Order $record, BostaService $bosta) {
                        try {
                            $bosta->createDelivery($record);
                            Notification::make()
                                ->title("تم الشحن ببوسطة (#{$record->bosta_tracking_number})")
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('فشل الشحن ببوسطة')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('bosta_awb')
                    ->label('البوليصة')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->visible(fn (Order $record) => ! empty($record->bosta_delivery_id))
                    ->url(fn (Order $record) => route('admin.bosta.awb', $record))
                    ->openUrlInNewTab(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_send_bosta')
                        ->label('إرسال المحدد لبوسطة')
                        ->icon(Heroicon::OutlinedPaperAirplane)
                        ->color('primary')
                        ->requiresConfirmation()
                        ->action(function (Collection $records, BostaService $bosta) {
                            $sent = 0;
                            $failed = 0;
                            foreach ($records as $order) {
                                if ($order->delivery_method !== 'home' || $order->status === 'cancelled') {
                                    continue;
                                }
                                if (! empty($order->bosta_delivery_id) && $order->bosta_state !== 'Terminated') {
                                    continue;
                                }
                                try {
                                    $bosta->createDelivery($order);
                                    $sent++;
                                } catch (\Throwable) {
                                    $failed++;
                                }
                            }
                            Notification::make()
                                ->title("تم إرسال {$sent} طلب لبوسطة" . ($failed > 0 ? " (فشل {$failed})" : ''))
                                ->color($failed > 0 ? 'warning' : 'success')
                                ->send();
                        }),
                    BulkAction::make('bulk_mass_awb')
                        ->label('طباعة البوليصات المجمعة (Mass AWB)')
                        ->icon(Heroicon::OutlinedPrinter)
                        ->action(function (Collection $records, $livewire) {
                            $ids = $records
                                ->filter(fn (Order $o) => ! empty($o->bosta_tracking_number))
                                ->pluck('id')
                                ->implode(',');

                            if ($ids === '') {
                                Notification::make()
                                    ->title('لا توجد طلبات مشحونة ببوسطة ضمن المحدد')
                                    ->warning()
                                    ->send();
                                return;
                            }

                            $url = route('admin.bosta.mass-awb', ['ids' => $ids]);
                            $livewire->js("window.open('{$url}', '_blank')");
                        }),
                ]),
            ]);
    }
}
