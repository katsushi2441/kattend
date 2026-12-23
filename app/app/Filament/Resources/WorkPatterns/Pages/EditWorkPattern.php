<?php

namespace App\Filament\Resources\WorkPatterns\Pages;

use App\Filament\Resources\WorkPatterns\WorkPatternResource;
use Filament\Resources\Pages\EditRecord;

class EditWorkPattern extends EditRecord
{
    protected static string $resource = WorkPatternResource::class;

    protected function getRedirectUrl(): string { return WorkPatternResource::getUrl('index'); }
}
