<?php

namespace App\Console\Commands;

use App\Models\AttendanceRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveGrant;
use App\Models\McpLog;
use App\Models\MonthClose;
use App\Models\Punch;
use App\Models\RequestEvent;
use App\Models\Schedule;
use App\Models\User;
use App\Models\WorkPattern;
use App\Services\Attendance;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * 見本のデータを作る（2026-12-23）。架空の会社「くらげ商事」の部署・勤務パターン・社員・アカウント・打刻・申請・有給の付与を入れる。
 * 人の名前はすべて作りもの（メールは example.com）。日付は「動かした日」から数えるので、いつ作り直しても同じ形になる。
 *   php artisan kattend:demo-seed          … 社員が1人もいないときだけ入れる
 *   php artisan kattend:demo-seed --fresh  … すべて消してから入れ直す（デモの初期化。記録も消す）
 */
class DemoSeed extends Command
{
    protected $signature = 'kattend:demo-seed {--fresh : すべて消してから入れ直す}';

    protected $description = '架空の会社「くらげ商事」の勤怠の見本を入れる';

    public function handle(): int
    {
        if ($this->option('fresh')) {
            // 記録・打刻は画面やモデルからは消せないので、デモの初期化だけは表ごと空にする
            foreach (['request_events', 'attendance_requests', 'punches', 'schedules', 'leave_grants', 'month_closes', 'audit_logs', 'mcp_logs', 'users', 'employees', 'departments', 'work_patterns', 'sessions'] as $t) {
                DB::table($t)->delete();
            }
            if (DB::getDriverName() === 'sqlite') {
                DB::statement("delete from sqlite_sequence where name in ('request_events','attendance_requests','punches','schedules','leave_grants','month_closes','audit_logs','mcp_logs','users','employees','departments','work_patterns')");
            }
            \Illuminate\Support\Facades\Cache::flush();
        } elseif (Employee::query()->exists()) {
            $this->error('社員がすでにいます。見本と混ざらないように止めました（消して入れ直すなら --fresh）。');
            return self::FAILURE;
        }
        mt_srand(20261223);
        $today = Carbon::parse(Attendance::workDate());

        $day = WorkPattern::create(['name' => '日勤', 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'workdays' => '1,2,3,4,5', 'legal_holiday_dow' => 0]);
        $early = WorkPattern::create(['name' => '早番', 'start_time' => '07:00', 'end_time' => '16:00', 'break_minutes' => 60, 'workdays' => '1,2,3,4,5,6', 'legal_holiday_dow' => 0]);
        $night = WorkPattern::create(['name' => '夜勤', 'start_time' => '21:00', 'end_time' => '06:00', 'break_minutes' => 60, 'workdays' => '1,2,3,4,5', 'legal_holiday_dow' => 0, 'day_start' => '12:00']);

        $somu = Department::create(['code' => 'SOMU', 'name' => '総務部']);
        $eigyo = Department::create(['code' => 'EIGYO', 'name' => '営業部']);
        $seizo = Department::create(['code' => 'SEIZO', 'name' => '製造部']);
        $start = $today->copy()->subMonths(2)->startOfMonth();
        $mk = fn ($no, $name, $kana, $dept, $title, $pat, $joined = '2019-04-01') => Employee::create(['no' => $no, 'name' => $name, 'kana' => $kana, 'department_id' => $dept->id,
            'title' => $title, 'email' => strtolower($no).'@example.com', 'joined_on' => $joined, 'status' => 'active', 'work_pattern_id' => $pat->id]);
        $emps = [
            'D9001' => $mk('D9001', '海野 さくら', 'うみの さくら', $somu, '総務部長', $day, '2012-04-01'),
            'D9002' => $mk('D9002', '浜田 ゆい', 'はまだ ゆい', $somu, null, $day, '2021-04-01'),
            'D1001' => $mk('D1001', '潮田 健一', 'しおた けんいち', $eigyo, '営業課長', $day, '2015-04-01'),
            'D1002' => $mk('D1002', '磯部 拓海', 'いそべ たくみ', $eigyo, null, $day, '2020-10-01'),
            'D1003' => $mk('D1003', '波多野 あおい', 'はたの あおい', $eigyo, null, $day, '2023-04-01'),
            'D2001' => $mk('D2001', '岬 大輔', 'みさき だいすけ', $seizo, '製造課長', $early, '2014-04-01'),
            'D2002' => $mk('D2002', '渚 誠', 'なぎさ まこと', $seizo, null, $early, '2022-04-01'),
            'D2003' => $mk('D2003', '入江 隼', 'いりえ しゅん', $seizo, null, $night, '2024-04-01'),
        ];
        $somu->update(['manager_employee_id' => $emps['D9001']->id]);
        $eigyo->update(['manager_employee_id' => $emps['D1001']->id]);
        $seizo->update(['manager_employee_id' => $emps['D2001']->id]);

        $demoPw = Hash::make((string) (config('kattend.demo_password') ?: Str::random(24)));
        $roles = ['D9001' => 'admin', 'D1001' => 'chief', 'D2001' => 'chief'];
        $demo = array_flip(array_values((array) config('kattend.demo_users')));
        foreach ($emps as $no => $e) {
            User::create(['name' => $e->name, 'login_id' => $no, 'email' => $e->email, 'role' => $roles[$no] ?? 'staff', 'employee_id' => $e->id, 'active' => true,
                'password' => isset($demo[$no]) ? $demoPw : Hash::make(Str::random(32))]);
        }
        // 有給休暇の付与（入社日から数えた付与日を、会社の決まりとして入れた見本）
        foreach ($emps as $no => $e) {
            $g1 = $today->copy()->subMonths(14)->startOfMonth();
            $g2 = $today->copy()->subMonths(2)->startOfMonth();
            LeaveGrant::create(['employee_id' => $e->id, 'granted_on' => $g1, 'days' => in_array($no, ['D1003', 'D2003'], true) ? 10 : 14, 'expires_on' => $g1->copy()->addYears(2)->subDay(), 'note' => '定期付与（見本）']);
            LeaveGrant::create(['employee_id' => $e->id, 'granted_on' => $g2, 'days' => in_array($no, ['D1003', 'D2003'], true) ? 11 : 16, 'expires_on' => $g2->copy()->addYears(2)->subDay(), 'note' => '定期付与（見本）']);
        }
        // 祝日の見本（予定: 所定休日）
        $holiday = $today->copy()->subMonth()->startOfMonth()->addDays(10);
        while (! in_array($holiday->dayOfWeek, [1, 2, 3, 4, 5], true)) {
            $holiday->addDay();
        }
        foreach ($emps as $e) {
            Schedule::create(['employee_id' => $e->id, 'date' => $holiday->toDateString(), 'kind' => 'holiday', 'memo' => '会社の休日（見本）']);
        }

        // 打刻: 2か月前の1日から、きのうまで
        $skip = [];   // 打刻を入れない日（休暇・打刻漏れの見本）
        $leaveDay = $this->workday($today->copy()->subMonth()->startOfMonth()->addDays(5));
        $skip['D1002'][$leaveDay->toDateString()] = true;
        $forgotOut = $this->workday($today->copy()->subDays(6));
        $longDays = [$this->workday($today->copy()->subMonth()->startOfMonth()->addDays(14)), $this->workday($today->copy()->subDays(9))];
        $holidayWork = $today->copy()->subMonth()->startOfMonth();
        while ($holidayWork->dayOfWeek !== 6) {
            $holidayWork->addDay();
        }
        for ($d = $start->copy(); $d->lt($today); $d->addDay()) {
            $ds = $d->toDateString();
            foreach ($emps as $no => $e) {
                $plan = Attendance::plan($e, $ds);
                if (isset($skip[$no][$ds])) {
                    continue;
                }
                $isHolidayWork = $no === 'D2002' && $d->isSameDay($holidayWork);
                if ($plan['kind'] !== 'work' && ! $isHolidayWork) {
                    continue;
                }
                $st = Carbon::parse($ds.' '.($plan['start'] ?? '07:00').':00');
                $in = $st->copy()->subSeconds(mt_rand(3 * 60, 18 * 60));
                if ($no === 'D1002' && $d->isSameDay($longDays[1])) {
                    $in = $st->copy()->addMinutes(12)->addSeconds(mt_rand(0, 59));   // 遅刻の見本
                }
                $len = ($plan['scheduled'] ?: 360) + (int) ($plan['break'] ?? 60);
                $out = $st->copy()->addMinutes($len)->addSeconds(mt_rand(1 * 60, 40 * 60));
                if ($no === 'D1001' && collect($longDays)->contains(fn ($x) => $x->isSameDay($d))) {
                    $out->addMinutes(180);   // 長い残業の見本
                }
                if (mt_rand(1, 5) === 1 && $plan['kind'] === 'work') {
                    $out->addMinutes(mt_rand(30, 110));   // ときどき残業
                }
                $rows = [['in', $in]];
                if ($no !== 'D9002') {   // 浜田さんは休憩の打刻をしない（勤務パターンの休憩を引く見本）
                    $bs = $st->copy()->addMinutes($no === 'D2003' ? 240 : 180)->addSeconds(mt_rand(0, 15 * 60));
                    $rows[] = ['break_start', $bs];
                    $rows[] = ['break_end', $bs->copy()->addMinutes(60)->addSeconds(mt_rand(0, 120))];
                }
                if (! ($no === 'D1003' && $d->isSameDay($forgotOut))) {
                    $rows[] = ['out', $out];
                }
                foreach ($rows as [$type, $at]) {
                    Punch::create(['employee_id' => $e->id, 'at' => $at, 'type' => $type, 'source' => 'web', 'by_user_id' => $e->user?->id, 'ip' => '192.0.2.10']);
                }
            }
        }
        // 今日: 何人かは出勤済み（デモで入る「担当」の波多野さんは、まだ打刻していない）
        foreach (['D1001', 'D1002', 'D9001', 'D2001', 'D2002'] as $no) {
            $e = $emps[$no];
            $plan = Attendance::plan($e, $today->toDateString());
            $at = Carbon::parse($today->toDateString().' '.($plan['start'] ?? '09:00').':00')->subMinutes(mt_rand(3, 15));
            if ($plan['kind'] === 'work' && $at->lt(now())) {
                Punch::create(['employee_id' => $e->id, 'at' => $at, 'type' => 'in', 'source' => 'web', 'by_user_id' => $e->user?->id, 'ip' => '192.0.2.10']);
            }
        }

        $u = fn ($no) => User::where('login_id', $no)->first();
        $req = function (string $no, array $f, string $status, ?string $by = null, ?string $reason = null) use ($emps, $u) {
            $r = AttendanceRequest::create(array_merge(['employee_id' => $emps[$no]->id, 'status' => 'draft', 'created_by_user_id' => $u($no)->id], $f));
            $r->addEvent('note', '下書きを作った', $u($no));
            if ($status === 'draft') {
                return $r;
            }
            $r->submit($u($no));
            if ($status === 'approved') {
                $r->approve($u($by));
            } elseif ($status === 'rejected') {
                $r->reject($u($by), (string) $reason);
            }
            return $r;
        };
        // 2か月前の分は承認済み → その月を締める
        $old = $this->workday($start->copy()->addDays(8));
        $req('D1003', ['type' => 'overtime', 'date' => $old->toDateString(), 'start_time' => '18:00', 'end_time' => '19:30', 'reason' => '月末の見積の作成'], 'approved', 'D1001');
        // 先月: 休暇（承認済み）・休日出勤（承認済み）
        $req('D1002', ['type' => 'leave', 'date' => $leaveDay->toDateString(), 'leave_kind' => 'paid', 'reason' => '私用'], 'approved', 'D1001');
        $req('D2002', ['type' => 'holiday_work', 'date' => $holidayWork->toDateString(), 'start_time' => '07:00', 'end_time' => '16:00', 'reason' => '設備の点検の立ち会い'], 'approved', 'D2001');
        $req('D1001', ['type' => 'overtime', 'date' => $longDays[0]->toDateString(), 'start_time' => '18:00', 'end_time' => '21:30', 'reason' => '展示会の準備'], 'approved', 'D9001');
        AuditLog::note('close', $start->format('Y-m').' を締めた', $u('D9001'), 'month:'.$start->format('Y-m'));
        MonthClose::create(['ym' => $start->format('Y-m'), 'closed' => true, 'closed_at' => now()->subMonth(), 'closed_by' => $u('D9001')->id]);
        // 今月: 打刻漏れの修正（承認待ち）・残業（差し戻し）・有給（承認待ち）・AI の下書き
        $req('D1003', ['type' => 'punch_fix', 'date' => $forgotOut->toDateString(), 'punch_type' => 'out', 'punch_time' => '18:10', 'reason' => '退勤の打刻を忘れました'], 'submitted');
        $req('D1002', ['type' => 'overtime', 'date' => $longDays[1]->toDateString(), 'start_time' => '18:00', 'end_time' => '20:00', 'reason' => '資料の作成'], 'rejected', 'D1001', 'この日は遅刻の連絡もいただいています。時間を確かめて出し直してください。');
        $next = $this->workday($today->copy()->addDays(7));
        $req('D2002', ['type' => 'leave', 'date' => $next->toDateString(), 'leave_kind' => 'paid_am', 'reason' => '通院'], 'submitted');
        $ai = AttendanceRequest::create(['employee_id' => $emps['D2003']->id, 'type' => 'leave', 'date' => $this->workday($today->copy()->addDays(10))->toDateString(),
            'leave_kind' => 'paid', 'reason' => '家族の行事', 'status' => 'draft', 'drafted_by_ai' => true]);
        $ai->addEvent('ai', 'AI が下書きを作った（Claude Code）', null, ['by' => 'Claude Code', 'body' => '見たもの: 本人からのメール（見本）']);

        $this->info('見本を入れました: 社員 '.count($emps).' 人・打刻 '.Punch::count().' 件・申請 '.AttendanceRequest::count().' 件');
        // 最後の1行は JSON（毎時の戻しのジョブが読む）
        $this->line(json_encode(['employees' => count($emps), 'punches' => Punch::count(), 'requests' => AttendanceRequest::count()]));
        return self::SUCCESS;
    }

    private function workday(Carbon $d): Carbon
    {
        while (! in_array($d->dayOfWeek, [1, 2, 3, 4, 5], true)) {
            $d->addDay();
        }
        return $d;
    }
}
