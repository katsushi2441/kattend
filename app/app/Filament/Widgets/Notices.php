<?php

namespace App\Filament\Widgets;

use App\Models\AttendanceRequest;
use App\Models\Employee;
use App\Services\Attendance;
use Filament\Widgets\Widget;

/**
 * 知らせ（打刻漏れ・出勤日なのに打刻なし・長い残業・月の8時間超の合計・自分の承認待ち・差し戻された申請）。
 * 見えるのは、自分が勤怠を見られる社員のぶんだけ。今月と先月を見る。
 */
class Notices extends Widget
{
    protected string $view = 'filament.widgets.notices';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 3;

    public static function items(\App\Models\User $u, int $limit = 40): array
    {
        $out = [];
        $todo = AttendanceRequest::with('employee')->where('status', 'submitted')->get()->filter(fn ($r) => $r->canApprove($u));
        foreach ($todo as $r) {
            $out[] = ['kind' => '承認待ち', 'color' => '#b45309', 'text' => $r->employee->name.'・'.AttendanceRequest::typeLabel($r->type).'（'.$r->date->format('n/j').' '.$r->detail().'）', 'url' => url('/admin/requests/'.$r->id)];
        }
        if ($u->employee_id) {
            foreach (AttendanceRequest::where('employee_id', $u->employee_id)->where('status', 'rejected')->get() as $r) {
                $out[] = ['kind' => '差し戻し', 'color' => '#b91c1c', 'text' => AttendanceRequest::typeLabel($r->type).'（'.$r->date->format('n/j').'）: '.$r->reject_reason, 'url' => url('/admin/requests/'.$r->id)];
            }
        }
        $ym = substr(Attendance::workDate(), 0, 7);
        $prev = \Illuminate\Support\Carbon::parse($ym.'-01')->subMonth()->format('Y-m');
        foreach (Employee::whereIn('id', $u->visibleEmployeeIds())->where('status', '!=', 'retired')->orderBy('no')->get() as $e) {
            foreach ([$prev, $ym] as $m) {
                $mm = Attendance::month($e, $m);
                foreach ($mm['month_issues'] as $t) {
                    $out[] = ['kind' => '月の残業', 'color' => '#7c2d12', 'text' => $e->name.'（'.$m.'）: '.$t, 'url' => url('/admin/timesheet?employee='.$e->id.'&ym='.$m)];
                }
                if ($mm['closed']) {
                    continue;
                }
                foreach ($mm['days'] as $d) {
                    foreach ($d['issues'] as $t) {
                        $out[] = ['kind' => str_starts_with($t, '長い残業') ? '長い残業' : '打刻漏れ', 'color' => str_starts_with($t, '長い残業') ? '#9a3412' : '#b91c1c',
                            'text' => $e->name.'・'.\Illuminate\Support\Carbon::parse($d['date'])->format('n/j').'（'.$d['dow'].'）: '.$t, 'url' => url('/admin/timesheet?employee='.$e->id.'&ym='.$m)];
                    }
                }
            }
        }
        return array_slice($out, 0, $limit);
    }

    protected function getViewData(): array
    {
        return ['items' => self::items(auth()->user())];
    }
}
