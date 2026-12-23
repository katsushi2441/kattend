<?php

namespace App\Filament\Pages;

use App\Models\Employee;
use App\Services\Attendance;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/** 勤務表（1人の1か月を日ごとに）。担当は自分だけ、責任者は部署の人、管理者は全員を選べる */
class TimeSheet extends Page
{
    protected string $view = 'filament.pages.time-sheet';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = '勤務表';

    protected static ?string $title = '勤務表';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'timesheet';

    #[Url]
    public ?int $employee = null;

    #[Url]
    public ?string $ym = null;

    public function mount(): void
    {
        $u = auth()->user();
        $this->ym = preg_match('/^\d{4}-\d{2}$/', (string) $this->ym) ? $this->ym : substr(Attendance::workDate(), 0, 7);
        if (! $this->employee || ! $u->canSeeEmployee((int) $this->employee)) {
            $this->employee = $u->employee_id ?? ($u->visibleEmployeeIds()[0] ?? null);
        }
    }

    public function shift(int $n): void
    {
        $this->ym = \Illuminate\Support\Carbon::parse($this->ym.'-01')->addMonths($n)->format('Y-m');
    }

    protected function getViewData(): array
    {
        $u = auth()->user();
        $choices = Employee::whereIn('id', $u->visibleEmployeeIds())->orderBy('no')->get();
        $e = $this->employee && $u->canSeeEmployee((int) $this->employee) ? Employee::find($this->employee) : null;
        return ['choices' => $choices, 'm' => $e ? Attendance::month($e, $this->ym) : null];
    }
}
