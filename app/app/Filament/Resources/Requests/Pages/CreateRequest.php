<?php

namespace App\Filament\Resources\Requests\Pages;

use App\Filament\Resources\Requests\RequestResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRequest extends CreateRecord
{
    protected static string $resource = RequestResource::class;

    protected static ?string $title = '勤怠の申請を作る';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $u = auth()->user();
        $data['employee_id'] = $u->employee_id;
        $data['created_by_user_id'] = $u->id;
        $data['status'] = 'draft';
        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->addEvent('note', '下書きを作った', auth()->user());
    }

    protected function getCreateFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateFormAction()->label('下書きとして保存する');
    }

    protected function getFormActions(): array
    {
        return [$this->getCreateFormAction(), $this->getCancelFormAction()];
    }

    protected function getRedirectUrl(): string
    {
        return RequestResource::getUrl('view', ['record' => $this->record]);
    }
}
