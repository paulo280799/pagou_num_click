<?php

namespace App\Filament\Platform\Resources\PlatformAccountResource\Pages;

use App\Filament\Platform\Resources\PlatformAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPlatformAccounts extends ListRecords
{
    protected static string $resource = PlatformAccountResource::class;

    protected static ?string $title = 'Contas';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova conta')];
    }
}
