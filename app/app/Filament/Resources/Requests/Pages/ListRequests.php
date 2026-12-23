<?php

namespace App\Filament\Resources\Requests\Pages;

use App\Filament\Resources\Requests\RequestResource;
use App\Models\AttendanceRequest;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListRequests extends ListRecords
{
    protected static string $resource = RequestResource::class;

    protected function getHeaderActions(): array
    {
        return RequestResource::canCreate() ? [CreateAction::make()->label('申請を作る')] : [];
    }

    private function approvable(): Builder
    {
        $u = auth()->user();
        $ids = RequestResource::getEloquentQuery()->where('status', 'submitted')->get()->filter(fn ($r) => $r->canApprove($u))->pluck('id');
        return AttendanceRequest::whereIn('id', $ids);
    }

    public function getTabs(): array
    {
        $u = auth()->user();
        $tabs = [];
        if ($u->employee_id) {
            $tabs['mine'] = Tab::make('自分の申請')->modifyQueryUsing(fn (Builder $query) => $query->where('employee_id', $u->employee_id));
        }
        if ($u->isChief()) {
            $ids = $this->approvable()->pluck('id');
            $tabs['approve'] = Tab::make('承認待ち')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('id', $ids))->badge($ids->count() ?: null);
            $tabs['all'] = Tab::make('すべて');
        }
        return count($tabs) > 1 ? $tabs : [];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        $tabs = $this->getCachedTabs();
        if (isset($tabs['approve']) && $this->approvable()->exists()) {
            return 'approve';
        }
        return $tabs ? array_key_first($tabs) : null;
    }
}
