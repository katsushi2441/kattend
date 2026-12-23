<?php

namespace App\Filament\Resources\Requests\Pages;

use App\Filament\Resources\Requests\RequestResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRequest extends EditRecord
{
    protected static string $resource = RequestResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('下書きを消す')->visible(fn () => $this->record->status === 'draft')];
    }

    protected function getRedirectUrl(): string
    {
        return RequestResource::getUrl('view', ['record' => $this->record]);
    }
}
