<?php

namespace App\Filament\Resources\Requests\Pages;

use App\Filament\Resources\Requests\RequestResource;
use App\Models\AttendanceRequest;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewRequest extends ViewRecord
{
    protected static string $resource = RequestResource::class;

    public function getTitle(): string { return AttendanceRequest::typeLabel($this->record->type).'（'.$this->record->date->format('Y-m-d').'）'; }

    protected function getHeaderActions(): array
    {
        $reload = fn () => $this->redirect(RequestResource::getUrl('view', ['record' => $this->record]), navigate: false);
        return [...array_map(fn ($a) => $a->after($reload), RequestResource::flowActions()), EditAction::make()->label('直す')];
    }
}
