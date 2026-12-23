<?php

namespace App\Filament\Resources\LeaveGrants\Pages;

use App\Filament\Resources\LeaveGrants\LeaveGrantResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLeaveGrant extends CreateRecord
{
    protected static string $resource = LeaveGrantResource::class;

    protected function getRedirectUrl(): string { return LeaveGrantResource::getUrl('index'); }
}
