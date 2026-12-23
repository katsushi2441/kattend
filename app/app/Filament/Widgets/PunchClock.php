<?php

namespace App\Filament\Widgets;

use App\Models\Punch;
use App\Services\Attendance;
use App\Services\PunchService;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

/** 打刻（ダッシュボードのいちばん上）。いまの状態で押せるボタンだけ出す。時刻はサーバーの時計 */
class PunchClock extends Widget
{
    protected string $view = 'filament.widgets.punch-clock';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    public static function canView(): bool { return (bool) auth()->user()?->employee; }

    public function punch(string $type): void
    {
        $u = auth()->user();
        try {
            $p = PunchService::punch($u->employee, $type, $u, request()->ip());
            Notification::make()->title(Punch::typeLabel($type).'を記録しました（'.$p->at->format('H:i:s').'）')->success()->send();
        } catch (\DomainException $e) {
            Notification::make()->title('打刻できませんでした')->body($e->getMessage())->danger()->send();
        }
    }

    protected function getViewData(): array
    {
        $e = auth()->user()->employee;
        $date = Attendance::workDate(null, $e);
        $state = PunchService::state($e);
        $day = Attendance::day($e, $date);
        return ['employee' => $e, 'date' => $date, 'state' => $state, 'stateLabel' => PunchService::STATES[$state],
            'allowed' => PunchService::allowed($state), 'day' => $day, 'plan' => $day['plan']];
    }
}
