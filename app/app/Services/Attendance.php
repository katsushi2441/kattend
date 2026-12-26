<?php

namespace App\Services;

use App\Models\AttendanceRequest;
use App\Models\Employee;
use App\Models\MonthClose;
use App\Models\Punch;
use App\Models\Schedule;
use App\Models\WorkPattern;
use Illuminate\Support\Carbon;

/**
 * 日ごと・月ごとの勤怠の計算（2026-12-23）。打刻は丸めず、秒で足してから分にする（切り捨て）。
 * 1日の区切りは、勤務パターンの「1日の区切り」（空なら KATTEND_DAY_START・既定 05:00）。区切り〜翌日の区切りの打刻を、その日の勤務として数える
 * （夜勤で日をまたいでも1日にまとまる。区切りは勤務の外に置く。21:00〜翌06:00 の夜勤なら 12:00 など）。
 *
 * 数えるもの（分）:
 *  - work      実労働 = 出勤〜退勤 − 休憩。休憩の打刻が1つも無く、勤務が6時間以上なら、勤務パターンの休憩の分を引く（auto_break に印）
 *  - overtime  所定外 = 出勤日は 実労働 − 所定の時間（マイナスは0）、休日は実労働すべて
 *  - over8     1日8時間を超えた分（法定休日の勤務は数えず、legal_holiday に入れる）。週40時間の超過は数えていない
 *  - night     深夜 = 22:00〜翌05:00 に働いた分（休憩を除く）
 *  - legal_holiday 法定休日に働いた分
 * 法律の判断はしない。数字は設定（勤務パターン・予定・.env）どおりの算数。
 */
class Attendance
{
    /** 1日の区切り（社員を渡すと、その人の勤務パターンの区切り） */
    public static function dayStart(?Employee $e = null): string
    {
        return $e ? $e->pattern()->dayStart() : (string) config('kattend.day_start', '05:00');
    }

    /** その日の勤務の区間 [始まり, 終わり) */
    public static function window(string $date, ?Employee $e = null): array
    {
        $s = Carbon::parse($date.' '.self::dayStart($e).':00');
        return [$s, $s->copy()->addDay()];
    }

    /** いまの時刻が、どの日の勤務か（区切りより前なら前の日） */
    public static function workDate(?Carbon $at = null, ?Employee $e = null): string
    {
        $at ??= now();
        $s = Carbon::parse($at->toDateString().' '.self::dayStart($e).':00');
        return ($at->lt($s) ? $at->copy()->subDay() : $at)->toDateString();
    }

    /** その日の勤務の「時:分」を日時にする（区切りより前の時刻は翌日。夜勤の退勤 06:00 など） */
    public static function at(Employee $e, string $date, string $hm): Carbon
    {
        $at = Carbon::parse($date.' '.$hm.':00');
        return WorkPattern::toMin($hm) < WorkPattern::toMin(self::dayStart($e)) ? $at->addDay() : $at;
    }

    /** 日の種類と所定（予定が入っていればそれ、無ければ勤務パターン） */
    public static function plan(Employee $e, string $date, ?Schedule $sch = null, ?WorkPattern $pat = null): array
    {
        $pat ??= $e->pattern();
        $sch ??= Schedule::where('employee_id', $e->id)->whereDate('date', $date)->first();
        $dow = (int) Carbon::parse($date)->dayOfWeek;
        if ($sch) {
            $kind = $sch->kind;
            $start = $sch->start_time ?: $pat->start_time;
            $end = $sch->end_time ?: $pat->end_time;
            $break = $sch->break_minutes ?? (int) $pat->break_minutes;
        } else {
            $kind = in_array($dow, $pat->workdayList(), true) ? 'work' : ($dow === (int) $pat->legal_holiday_dow ? 'legal_holiday' : 'holiday');
            [$start, $end, $break] = [$pat->start_time, $pat->end_time, (int) $pat->break_minutes];
        }
        $scheduled = $kind === 'work' ? max(0, WorkPattern::span($start, $end) - $break) : 0;
        return ['kind' => $kind, 'start' => $kind === 'work' ? $start : null, 'end' => $kind === 'work' ? $end : null,
            'break' => $break, 'scheduled' => $scheduled, 'from_schedule' => (bool) $sch];
    }

    /** 1日ぶんの計算。$punches・$leaves を渡すと読み直さない（月の計算で使う） */
    public static function day(Employee $e, string $date, $punches = null, $leaves = null, ?Schedule $sch = null): array
    {
        [$ws, $we] = self::window($date, $e);
        $punches ??= Punch::valid()->where('employee_id', $e->id)->where('at', '>=', $ws)->where('at', '<', $we)->orderBy('at')->orderBy('id')->get();
        $leaves ??= AttendanceRequest::where('employee_id', $e->id)->where('type', 'leave')->where('status', 'approved')->whereDate('date', $date)->get();
        $plan = self::plan($e, $date, $sch);
        $now = now();
        $past = $we->lte($now);   // その日の区間が終わっている

        $spans = [];
        $breaks = [];
        $issues = [];
        $in = null;
        $bs = null;
        $hasBreakPunch = false;
        foreach ($punches as $p) {
            $t = $p->at->copy();
            switch ($p->type) {
                case 'in':
                    if ($in) {
                        $issues[] = '退勤の打刻が無いまま、次の出勤（'.$t->format('H:i').'）があります';
                    }
                    $in = $t;
                    break;
                case 'out':
                    if (! $in) {
                        $issues[] = '出勤の打刻が無い退勤（'.$t->format('H:i').'）があります';
                        break;
                    }
                    if ($bs) {
                        $breaks[] = [$bs, $t];
                        $issues[] = '休憩終了の打刻がありません';
                        $bs = null;
                    }
                    $spans[] = [$in, $t];
                    $in = null;
                    break;
                case 'break_start':
                    $hasBreakPunch = true;
                    if ($in && ! $bs) {
                        $bs = $t;
                    }
                    break;
                case 'break_end':
                    $hasBreakPunch = true;
                    if ($bs) {
                        $breaks[] = [$bs, $t];
                        $bs = null;
                    } else {
                        $issues[] = '休憩開始の打刻が無い休憩終了（'.$t->format('H:i').'）があります';
                    }
                    break;
            }
        }
        $working = false;
        if ($in) {
            if ($past) {
                $issues[] = '退勤の打刻がありません';
            } else {
                $working = true;   // いま勤務中（集計には、いまの時刻までを入れない）
            }
        }

        $sec = fn ($a, $b) => max(0, $b->getTimestamp() - $a->getTimestamp());
        $overlap = function (array $x, array $y) use ($sec) {
            $a = $x[0]->gt($y[0]) ? $x[0] : $y[0];
            $b = $x[1]->lt($y[1]) ? $x[1] : $y[1];
            return $b->gt($a) ? $sec($a, $b) : 0;
        };
        $spanSec = array_sum(array_map(fn ($s) => $sec($s[0], $s[1]), $spans));
        $breakSec = 0;
        foreach ($breaks as $b) {
            foreach ($spans as $s) {
                $breakSec += $overlap($s, $b);
            }
        }
        $autoBreak = false;
        if (! $hasBreakPunch && $spanSec >= 6 * 3600 && $plan['break'] > 0) {
            $breakSec = $plan['break'] * 60;
            $autoBreak = true;
        }
        $workSec = max(0, $spanSec - $breakSec);

        // 深夜（22:00〜翌05:00）。休憩の打刻があればその分を除く。自動で引いた休憩は深夜から引かない
        // 1日の区切りを 05:00 より前にした早朝の勤務では、その日の 0:00〜05:00 も深夜に入る
        $nights = [[Carbon::parse($date.' 00:00:00'), Carbon::parse($date.' 05:00:00')],
            [Carbon::parse($date.' 22:00:00'), Carbon::parse($date.' 05:00:00')->addDay()]];
        $nightSec = 0;
        foreach ($nights as $night) {
            foreach ($spans as $s) {
                $nightSec += $overlap($s, $night);
            }
            foreach ($breaks as $b) {
                $nightSec -= $overlap($b, $night);
            }
        }
        $nightSec = max(0, $nightSec);

        $work = intdiv($workSec, 60);
        $kind = $plan['kind'];
        $overtime = $kind === 'work' ? max(0, $work - $plan['scheduled']) : $work;
        $legalHoliday = $kind === 'legal_holiday' ? $work : 0;
        $over8 = $kind === 'legal_holiday' ? 0 : max(0, $work - 480);

        $paidDays = 0.0;
        $leaveLabels = [];
        foreach ($leaves as $l) {
            $paidDays += $l->paidDays();
            $leaveLabels[] = AttendanceRequest::LEAVE_KINDS[$l->leave_kind] ?? $l->leave_kind;
        }
        $fullLeave = $leaves->contains(fn ($l) => in_array($l->leave_kind, ['paid', 'special', 'absence'], true));
        $amLeave = $leaves->contains(fn ($l) => $l->leave_kind === 'paid_am');
        $pmLeave = $leaves->contains(fn ($l) => $l->leave_kind === 'paid_pm');

        $first = $spans[0][0] ?? ($in ?: null);
        $last = $spans ? end($spans)[1] : null;
        $late = 0;
        $early = 0;
        if ($kind === 'work' && ! $fullLeave && $plan['start']) {
            if ($first && ! $amLeave) {
                $late = max(0, intdiv($first->getTimestamp() - Carbon::parse($date.' '.$plan['start'].':00')->getTimestamp(), 60));
            }
            if ($last && ! $in && ! $pmLeave) {
                $endAt = Carbon::parse($date.' '.$plan['end'].':00');
                if (WorkPattern::toMin($plan['end']) < WorkPattern::toMin($plan['start'])) {
                    $endAt->addDay();
                }
                $early = max(0, intdiv($endAt->getTimestamp() - $last->getTimestamp(), 60));
            }
        }
        $absent = $kind === 'work' && $past && $punches->isEmpty() && ! $fullLeave && ! ($amLeave && $pmLeave);
        if ($absent) {
            $issues[] = '出勤日ですが打刻がありません（休暇の申請もありません）';
        }
        $longOt = (int) config('kattend.long_overtime_minutes', 120);
        if (max($overtime, $over8) >= $longOt && $longOt > 0) {
            $issues[] = '長い残業（所定外 '.self::hm($overtime).'）';
        }

        return [
            'date' => $date, 'dow' => WorkPattern::DOW[(int) Carbon::parse($date)->dayOfWeek], 'kind' => $kind, 'plan' => $plan,
            'punches' => $punches, 'first_in' => $first?->format('H:i'), 'last_out' => $last?->format('H:i'),
            'work' => $work, 'break' => intdiv($breakSec, 60), 'auto_break' => $autoBreak, 'overtime' => $overtime, 'over8' => $over8,
            'night' => intdiv($nightSec, 60), 'legal_holiday' => $legalHoliday, 'late' => $late, 'early' => $early,
            'paid_days' => $paidDays, 'leaves' => $leaveLabels, 'absent' => $absent, 'working' => $working, 'issues' => $issues,
            'closed' => MonthClose::isClosed($date), 'corrected' => $punches->contains(fn ($p) => $p->source === 'correction'),
        ];
    }

    /** 月ぶん（日ごとの行と合計） */
    public static function month(Employee $e, string $ym): array
    {
        $start = Carbon::parse($ym.'-01');
        $end = $start->copy()->endOfMonth();
        [$ws] = self::window($start->toDateString(), $e);
        [, $we] = self::window($end->toDateString(), $e);
        $allPunches = Punch::valid()->where('employee_id', $e->id)->where('at', '>=', $ws)->where('at', '<', $we)->orderBy('at')->orderBy('id')->get();
        $allLeaves = AttendanceRequest::where('employee_id', $e->id)->where('type', 'leave')->where('status', 'approved')
            ->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())->get();   // 日付は 00:00:00 つきで入るので、文字のままくらべると月の最後の日が落ちる
        $schedules = Schedule::where('employee_id', $e->id)->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())->get()
            ->keyBy(fn ($s) => $s->date->toDateString());
        $days = [];
        $sum = ['scheduled_days' => 0, 'worked_days' => 0, 'holiday_work_days' => 0, 'paid_days' => 0.0, 'absent_days' => 0, 'late_count' => 0, 'early_count' => 0,
            'work' => 0, 'overtime' => 0, 'over8' => 0, 'night' => 0, 'legal_holiday' => 0, 'scheduled' => 0, 'issues' => 0];
        $joined = $e->joined_on?->toDateString();
        $left = $e->left_on?->toDateString();
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $ds = $d->toDateString();
            if (($joined && $ds < $joined) || ($left && $ds > $left)) {
                continue;   // 在籍していない日は数えない
            }
            [$a, $b] = self::window($ds, $e);
            $p = $allPunches->filter(fn ($x) => $x->at->gte($a) && $x->at->lt($b))->values();
            $l = $allLeaves->filter(fn ($x) => $x->date->toDateString() === $ds)->values();
            $row = self::day($e, $ds, $p, $l, $schedules[$ds] ?? null);
            $days[] = $row;
            $sum['scheduled_days'] += $row['kind'] === 'work' ? 1 : 0;
            $sum['scheduled'] += $row['plan']['scheduled'];
            $sum['worked_days'] += ($row['first_in'] !== null) ? 1 : 0;
            $sum['holiday_work_days'] += ($row['first_in'] !== null && $row['kind'] !== 'work') ? 1 : 0;
            $sum['paid_days'] += $row['paid_days'];
            $sum['absent_days'] += ($row['absent'] || $l->contains(fn ($x) => $x->leave_kind === 'absence')) ? 1 : 0;   // 承認した「欠勤」も数える
            $sum['late_count'] += $row['late'] > 0 ? 1 : 0;
            $sum['early_count'] += $row['early'] > 0 ? 1 : 0;
            foreach (['work', 'overtime', 'over8', 'night', 'legal_holiday'] as $k) {
                $sum[$k] += $row[$k];
            }
            $sum['issues'] += count($row['issues']);
        }
        $warn = (int) config('kattend.monthly_over8_warn_minutes', 2160);
        $monthIssues = [];
        if ($warn > 0 && $sum['over8'] >= $warn) {
            $monthIssues[] = '1日8時間を超えた時間の合計が '.self::hm($sum['over8']).'（知らせの目安 '.self::hm($warn).'）。36協定で決めた時間と照らしてください';
        }
        return ['employee' => $e, 'ym' => $ym, 'days' => $days, 'sum' => $sum, 'month_issues' => $monthIssues, 'closed' => MonthClose::where('ym', $ym)->where('closed', true)->exists()];
    }

    public static function hm(int $min): string
    {
        return intdiv($min, 60).':'.str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT);
    }
}
