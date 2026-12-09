<?php

namespace App\Filament\Resources\Products\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('اسم المنتج')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('brand')
                    ->label('الماركة')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->label('القسم')
                    ->sortable(),
                TextColumn::make('original_price')
                    ->label('السعر الأصلي')
                    ->formatStateUsing(fn ($state) => $state !== null ? number_format((float) $state, 0) . ' ج.م' : '—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('price')
                    ->label('السعر للعميل')
                    ->formatStateUsing(fn ($state, $record) => $record->hide_price ? 'بدون سعر (واتساب)' : number_format((int) $state) . ' ج.م')
                    ->description(fn ($record) => (! $record->hide_price && $record->original_price !== null)
                        ? sprintf('أصلي %s | مكان %s | صيانة %s', number_format((float) $record->original_price, 0), number_format($record->place_fee_amount, 0), number_format($record->maintenance_fee_amount, 0))
                        : null)
                    ->sortable(),
                TextColumn::make('old_price')
                    ->label('قبل الخصم')
                    ->formatStateUsing(fn ($state) => $state ? number_format((int) $state) . ' ج.م' : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('stock')
                    ->label('المخزون')
                    ->sortable()
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state <= 3 => 'danger',
                        $state <= 10 => 'warning',
                        default => 'success',
                    }),
                ToggleColumn::make('is_active')
                    ->label('مفعّل'),
                IconColumn::make('is_best_seller')
                    ->label('الأكثر مبيعاً')
                    ->boolean()
                    ->toggleable(),
                IconColumn::make('is_weekly_offer')
                    ->label('عرض أسبوعي')
                    ->boolean()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('category_id')
                    ->label('القسم')
                    ->relationship('category', 'name'),
                TernaryFilter::make('is_active')
                    ->label('الحالة'),
                Filter::make('low_stock')
                    ->label('مخزون منخفض (<= 3)')
                    ->query(fn ($query) => $query->where('stock', '<=', 3)),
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
