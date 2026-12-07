<?php

namespace App\Filament\Resources\ListingPackages\Pages;

use App\Filament\Resources\ListingPackages\ListingPackageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditListingPackage extends EditRecord
{
    protected static string $resource = ListingPackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
