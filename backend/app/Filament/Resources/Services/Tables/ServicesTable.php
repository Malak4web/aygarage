<?php

namespace App\Filament\Resources\Services\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ServicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الخدمة')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('code')
                    ->label('الكود')
                    ->badge(),
                TextColumn::make('duration_label')
                    ->label('المدة'),
                TextColumn::make('original_price')
                    ->label('السعر الأصلي')
                    ->formatStateUsing(fn ($state) => $state !== null ? number_format((float) $state, 0) . ' ج.م' : '—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('price')
                    ->label('السعر للعميل')
                    ->formatStateUsing(fn ($state) => $state ? number_format((int) $state) . ' ج.م' : 'حسب الفحص')
                    ->description(fn ($record) => $record->original_price !== null
                        ? sprintf('أصلي %s | مكان %s | صيانة %s', number_format((float) $record->original_price, 0), number_format($record->place_fee_amount, 0), number_format($record->maintenance_fee_amount, 0))
                        : null)
                    ->sortable(),
                TextColumn::make('price_label')
                    ->label('وصف السعر'),
                ToggleColumn::make('is_active')
                    ->label('مفعّلة'),
                TextColumn::make('sort')
                    ->label('الترتيب')
                    ->sortable(),
            ])
            ->defaultSort('sort', 'asc')
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('الحالة'),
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
}
