<?php

namespace App\Filament\Widgets;

use App\Services\Attendance;
use App\Services\LeaveBalance;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** 自分の今月（実労働・所定外・深夜・有給の残り） */
class MyMonth extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = '自分の今月';

    public static function canView(): bool { return (bool) auth()->user()?->employee; }

    protected function getStats(): array
    {
        $e = auth()->user()->employee;
        $m = Attendance::month($e, substr(Attendance::workDate(), 0, 7));
        $s = $m['sum'];
        $lb = LeaveBalance::summary($e);
        return [
            Stat::make('実労働', Attendance::hm($s['work']))->description('出勤 '.$s['worked_days'].' 日 ／ 所定 '.$s['scheduled_days'].' 日'),
            Stat::make('所定外', Attendance::hm($s['overtime']))->description('1日8時間超 '.Attendance::hm($s['over8']).'・深夜 '.Attendance::hm($s['night'])),
            Stat::make('有給の残り', rtrim(rtrim(number_format($lb['remaining'], 1), '0'), '.').' 日')->description('今月の取得 '.$s['paid_days'].' 日'),
            Stat::make('要確認', (string) $s['issues'].' 件')->description('打刻漏れ・長い残業など')->color($s['issues'] ? 'danger' : 'success'),
        ];
    }
}
