<?php

namespace App\Filament\Resources\LeaveGrants\Pages;

use App\Filament\Resources\LeaveGrants\LeaveGrantResource;
use Filament\Resources\Pages\ListRecords;

class ListLeaveGrants extends ListRecords
{
    protected static string $resource = LeaveGrantResource::class;

    protected function getHeaderActions(): array { return LeaveGrantResource::canCreate() ? [\Filament\Actions\CreateAction::make()] : []; }
}
