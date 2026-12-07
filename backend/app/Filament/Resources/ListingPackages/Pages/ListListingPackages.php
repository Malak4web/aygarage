<?php

namespace App\Filament\Resources\ListingPackages\Pages;

use App\Filament\Resources\ListingPackages\ListingPackageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListListingPackages extends ListRecords
{
    protected static string $resource = ListingPackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('إضافة باقة جديدة'),
        ];
    }
}
