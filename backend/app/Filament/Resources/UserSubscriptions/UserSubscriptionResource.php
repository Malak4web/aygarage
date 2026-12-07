<?php

namespace App\Filament\Resources\UserSubscriptions;

use App\Filament\Resources\UserSubscriptions\Pages\CreateUserSubscription;
use App\Filament\Resources\UserSubscriptions\Pages\EditUserSubscription;
use App\Filament\Resources\UserSubscriptions\Pages\ListUserSubscriptions;
use App\Models\ListingPackage;
use App\Models\UserSubscription;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UserSubscriptionResource extends Resource
{
    protected static ?string $model = UserSubscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    public static function getModelLabel(): string
    {
        return 'اشتراك باقة';
    }

    public static function getPluralModelLabel(): string
    {
        return 'اشتراكات الباقات';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'إعلانات المستخدمين والباقات';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = UserSubscription::where('status', 'pending')->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('user_id')
                ->label('العميل')
                ->relationship('user', 'name')
                ->searchable(['name', 'phone'])
                ->preload()
                ->required(),
            Select::make('listing_package_id')
                ->label('الباقة')
                ->relationship('package', 'name')
                ->live()
                ->afterStateUpdated(function ($state, $set) {
                    $pkg = $state ? ListingPackage::find($state) : null;
                    if ($pkg) {
                        $set('price_paid', (float) $pkg->price);
                    }
                })
                ->required(),
            TextInput::make('price_paid')
                ->label('المبلغ المدفوع (ج.م)')
                ->numeric()
                ->minValue(0)
                ->required(),
            Select::make('payment_method')
                ->label('طريقة الدفع')
                ->options([
                    'vodafone_cash' => 'فودافون كاش',
                    'instapay' => 'إنستاباي',
                    'cash' => 'كاش',
                ])
                ->default('vodafone_cash')
                ->required(),
            Select::make('status')
                ->label('حالة الاشتراك')
                ->options(UserSubscription::STATUS_LABELS)
                ->default('pending')
                ->required(),
            DateTimePicker::make('starts_at')
                ->label('تاريخ البدء'),
            DateTimePicker::make('ends_at')
                ->label('تاريخ الانتهاء'),
            FileUpload::make('payment_receipt')
                ->label('صورة إيصال التحويل')
                ->disk('public')
                ->directory('subscription-receipts')
                ->image()
                ->openable()
                ->downloadable()
                ->columnSpanFull(),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->rows(2)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label('العميل')
                    ->searchable()
                    ->description(fn (UserSubscription $r) => $r->user?->phone)
                    ->weight('bold'),
                TextColumn::make('package.name')
                    ->label('الباقة')
                    ->badge()
                    ->color('info'),
                TextColumn::make('price_paid')
                    ->label('المبلغ')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0) . ' ج.م'),
                TextColumn::make('payment_method')
                    ->label('طريقة الدفع')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'vodafone_cash' => 'فودافون كاش',
                        'instapay' => 'إنستاباي',
                        default => 'كاش',
                    })
                    ->url(fn (UserSubscription $r) => $r->payment_receipt ? asset('storage/' . ltrim($r->payment_receipt, '/')) : null, shouldOpenInNewTab: true)
                    ->description(fn (UserSubscription $r) => $r->payment_receipt ? 'اضغط لمعاينة الإيصال' : null),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'active' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => UserSubscription::STATUS_LABELS[$state] ?? $state),
                TextColumn::make('ends_at')
                    ->label('تنتهي في')
                    ->date('Y-m-d')
                    ->placeholder('—'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(UserSubscription::STATUS_LABELS),
            ])
            ->recordActions([
                Action::make('activate')
                    ->label('تفعيل الباقة')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (UserSubscription $r) => $r->status === 'pending')
                    ->requiresConfirmation()
                    ->action(function (UserSubscription $record): void {
                        $days = max(1, (int) ($record->package?->duration_days ?? 30));
                        $record->update([
                            'status' => 'active',
                            'starts_at' => now(),
                            'ends_at' => now()->addDays($days),
                        ]);

                        Notification::make()
                            ->title('تم تفعيل الباقة للعميل وتسجيل الإيراد في الخزينة')
                            ->success()
                            ->send();
                    }),
                Action::make('reject')
                    ->label('رفض')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (UserSubscription $r) => $r->status === 'pending')
                    ->requiresConfirmation()
                    ->action(function (UserSubscription $record): void {
                        $record->update(['status' => 'rejected']);

                        Notification::make()
                            ->title('تم رفض طلب الاشتراك')
                            ->warning()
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
            'index' => ListUserSubscriptions::route('/'),
            'create' => CreateUserSubscription::route('/create'),
            'edit' => EditUserSubscription::route('/{record}/edit'),
        ];
    }
}
