<?php

namespace App\Mcp;

use App\Models\AttendanceRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\MonthClose;
use App\Models\Punch;
use App\Services\Attendance;
use App\Services\LeaveBalance;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * MCP の道具（2026-12-23）。AI ができるのは、ここにある操作だけ。
 *  - 読む: 社員・打刻・勤務表（日ごと）・月の集計・申請・いま誰待ちか・気になる点・有給の残り・記録
 *  - 点検する: 申請する前に足りないもの・同じ日の同じ種類の申請が他にもないか・締めてある月か
 *  - メモを残す: 申請の記録に「AIのメモ」を1行（状態は変わらない）
 *  - 下書きを作る: 本人の申請の下書き（申請するのは本人）
 * 打刻・打刻の直接の修正・承認・差し戻し・月の締めと解除・CSV は、人が画面で行う。AI の道具は無い。
 */
class Tools
{
    public static function definitions(): array
    {
        $o = fn (array $props = [], array $req = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $req];
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];
        $emp = $str('社員（社員番号・名前の一部・id）');
        $ym = $str('月 YYYY-MM（既定は今月）');
        return [
            ['name' => 'attend_employees', 'description' => '社員の一覧（社員番号・名前・部署・役職・在籍・勤務パターン・アカウントの役割）。',
                'inputSchema' => $o(['q' => $str('社員番号・名前・部署の一部'), 'include_retired' => ['type' => 'boolean', 'description' => '退職した人も出す']])],
            ['name' => 'attend_punches', 'description' => '打刻（丸めない生データ・秒まで）。取り消した打刻も、印つきで出せる。',
                'inputSchema' => $o(['employee' => $emp, 'from' => $str('YYYY-MM-DD から'), 'to' => $str('YYYY-MM-DD まで'), 'include_voided' => ['type' => 'boolean', 'description' => '取り消した打刻も出す']], ['employee', 'from', 'to'])],
            ['name' => 'attend_timesheet', 'description' => '1人の1か月の勤務表（日ごとの予定・出勤・退勤・休憩・実労働・所定外・1日8時間超・深夜・法定休日・遅刻・早退・休暇・要確認）と合計。時間は分。',
                'inputSchema' => $o(['employee' => $emp, 'ym' => $ym], ['employee'])],
            ['name' => 'attend_summary', 'description' => '月の集計（社員ごとの合計）と、締めてあるか。時間は分。',
                'inputSchema' => $o(['ym' => $ym])],
            ['name' => 'attend_issues', 'description' => '気になる点（打刻漏れ・出勤日なのに打刻なし・長い残業・月の8時間超の合計）。締めの前の確認に使う。',
                'inputSchema' => $o(['ym' => $ym, 'employee' => $str('社員（省略で全員）')])],
            ['name' => 'attend_requests', 'description' => '勤怠の申請の一覧（新しい順）。種類: punch_fix=打刻の修正 overtime=残業 leave=休暇 holiday_work=休日出勤。状態: draft submitted approved rejected',
                'inputSchema' => $o(['status' => $str('状態（カンマ区切り）'), 'type' => $str('種類'), 'employee' => $str('社員'), 'from' => $str('日付 YYYY-MM-DD から'), 'to' => $str('YYYY-MM-DD まで'), 'limit' => $int('最大件数（既定 50）')])],
            ['name' => 'attend_request', 'description' => '1件の申請の中身と記録。',
                'inputSchema' => $o(['request' => $str('申請番号（AT-2026-0001）か id')], ['request'])],
            ['name' => 'attend_queue', 'description' => 'いま誰待ちか（承認待ちの申請と、承認する人・待っている日数／差し戻されて本人待ちの申請）。',
                'inputSchema' => $o()],
            ['name' => 'attend_leave', 'description' => '有給休暇の付与と残り（今日の時点）。',
                'inputSchema' => $o(['employee' => $emp], ['employee'])],
            ['name' => 'attend_audit', 'description' => '記録（打刻・修正の承認・締め・解除・CSV・社員とアカウントの変更・ログイン）。',
                'inputSchema' => $o(['from' => $str('YYYY-MM-DD から'), 'to' => $str('YYYY-MM-DD まで'), 'action' => $str('punch・punch_fix・approve・close・reopen・csv・employee・account・login・leave_grant'), 'limit' => $int('最大件数（既定 100）')])],
            ['name' => 'attend_check', 'description' => '申請を点検する（申請する前に足りないもの・同じ日の同じ種類の申請が他にもないか・締めてある月か・その日の打刻）。結果は決めつけずに「確かめてほしいこと」として伝える。',
                'inputSchema' => $o(['request' => $str('申請番号か id')], ['request'])],
            ['name' => 'attend_note', 'description' => '申請の記録に AI のメモを1行残す（点検の結果など）。状態は変わらない。',
                'inputSchema' => $o(['request' => $str('申請番号か id'), 'summary' => $str('ひとこと'), 'body' => $str('詳しく')], ['request', 'summary'])],
            ['name' => 'attend_draft', 'description' => '本人の勤怠の申請の下書きを作る（申請はしない。本人が画面で確かめて申請する）。時刻・日付は、本人の話やメールなど資料にあるものだけ。',
                'inputSchema' => $o([
                    'employee' => $emp, 'type' => $str('punch_fix・overtime・leave・holiday_work'), 'date' => $str('日付 YYYY-MM-DD'),
                    'punch_type' => $str('打刻の修正: in・out・break_start・break_end'), 'punch_time' => $str('打刻の修正: 正しい時刻 HH:MM'),
                    'target_punch_id' => $int('打刻の修正: 取り消す打刻の id（押し間違えたとき）'),
                    'start_time' => $str('残業・休日出勤: 始まり HH:MM'), 'end_time' => $str('終わり HH:MM'),
                    'leave_kind' => $str('休暇: paid・paid_am・paid_pm・special・absence'),
                    'reason' => $str('理由'), 'source' => $str('何を見て作ったか（本人の話・メール など）'),
                ], ['employee', 'type', 'date', 'source'])],
        ];
    }

    /** @return array{0: mixed, 1: string} */
    public static function call(string $name, array $a, string $client): array
    {
        return match ($name) {
            'attend_employees' => self::employees($a),
            'attend_punches' => self::punches($a),
            'attend_timesheet' => self::timesheet($a),
            'attend_summary' => self::summary($a),
            'attend_issues' => self::issues($a),
            'attend_requests' => self::requests($a),
            'attend_request' => self::request($a),
            'attend_queue' => self::queue(),
            'attend_leave' => self::leave($a),
            'attend_audit' => self::audit($a),
            'attend_check' => self::check($a),
            'attend_note' => self::note($a, $client),
            'attend_draft' => self::draft($a, $client),
            default => throw new RuntimeException("「{$name}」という道具はありません。打刻・打刻の修正・承認・差し戻し・月の締め・CSV は人が画面で行います。"),
        };
    }

    // ---------------------------------------------------------------- 共通

    private static function date(string $s): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            throw new RuntimeException("日付「{$s}」は YYYY-MM-DD の形で渡してください。");
        }
        return $s;
    }

    private static function ym(?string $s): string
    {
        $s = (string) ($s ?: substr(Attendance::workDate(), 0, 7));
        if (! preg_match('/^\d{4}-\d{2}$/', $s)) {
            throw new RuntimeException("月「{$s}」は YYYY-MM の形で渡してください。");
        }
        return $s;
    }

    private static function employee(string $q): Employee
    {
        $q = trim($q);
        $e = Employee::where('no', $q)->first() ?? (ctype_digit($q) ? Employee::find((int) $q) : null);
        if ($e) {
            return $e;
        }
        $hits = Employee::where('name', 'like', "%$q%")->get();
        if ($hits->count() === 1) {
            return $hits->first();
        }
        throw new RuntimeException($hits->isEmpty() ? "社員「{$q}」が見つかりません。" : "社員「{$q}」に当たる人が {$hits->count()} 人います。社員番号で渡してください。");
    }

    private static function findRequest(string $q): AttendanceRequest
    {
        $r = AttendanceRequest::where('no', trim($q))->first() ?? (ctype_digit(trim($q)) ? AttendanceRequest::find((int) $q) : null);
        if (! $r) {
            throw new RuntimeException("申請「{$q}」が見つかりません。");
        }
        return $r;
    }

    private static function brief(AttendanceRequest $r): array
    {
        return ['id' => $r->id, 'no' => $r->no, 'status' => $r->status, 'status_label' => AttendanceRequest::statusLabel($r->status),
            'type' => $r->type, 'type_label' => AttendanceRequest::typeLabel($r->type), 'date' => $r->date->toDateString(), 'detail' => $r->detail(),
            'employee' => $r->employee?->label(), 'reason' => $r->reason, 'approver' => $r->approver?->name, 'submitted_at' => $r->submitted_at?->format('Y-m-d H:i'),
            'reject_reason' => $r->reject_reason, 'drafted_by_ai' => (bool) $r->drafted_by_ai];
    }

    private static function dayRow(array $d): array
    {
        return ['date' => $d['date'], 'dow' => $d['dow'], 'kind' => $d['kind'], 'plan' => $d['plan']['start'] ? $d['plan']['start'].'-'.$d['plan']['end'] : null,
            'first_in' => $d['first_in'], 'last_out' => $d['last_out'], 'break' => $d['break'], 'auto_break' => $d['auto_break'], 'work' => $d['work'],
            'overtime' => $d['overtime'], 'over8' => $d['over8'], 'night' => $d['night'], 'legal_holiday' => $d['legal_holiday'], 'late' => $d['late'],
            'early' => $d['early'], 'leaves' => $d['leaves'], 'issues' => $d['issues']];
    }

    // ---------------------------------------------------------------- 読む

    private static function employees(array $a): array
    {
        $q = trim((string) ($a['q'] ?? ''));
        $rows = Employee::with(['department', 'workPattern', 'user'])
            ->when(empty($a['include_retired']), fn ($w) => $w->where('status', '!=', 'retired'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('no', 'like', "%$q%")->orWhere('name', 'like', "%$q%")->orWhereHas('department', fn ($d) => $d->where('name', 'like', "%$q%"))))
            ->orderBy('no')->get()->map(fn (Employee $e) => ['id' => $e->id, 'no' => $e->no, 'name' => $e->name, 'department' => $e->department?->name,
                'title' => $e->title, 'status' => $e->statusLabel(), 'work_pattern' => $e->pattern()->label(), 'account_role' => $e->user?->roleLabel()])->all();
        return [['employees' => $rows], count($rows).'人'];
    }

    private static function punches(array $a): array
    {
        $e = self::employee((string) $a['employee']);
        [$ws] = Attendance::window(self::date((string) $a['from']), $e);
        [, $we] = Attendance::window(self::date((string) $a['to']), $e);
        $rows = Punch::where('employee_id', $e->id)->where('at', '>=', $ws)->where('at', '<', $we)
            ->when(empty($a['include_voided']), fn ($q) => $q->whereNull('voided_at'))->orderBy('at')->limit(2000)->get()
            ->map(fn (Punch $p) => ['id' => $p->id, 'at' => $p->at->format('Y-m-d H:i:s'), 'type' => $p->type, 'type_label' => Punch::typeLabel($p->type),
                'source' => $p->source, 'voided_at' => $p->voided_at?->format('Y-m-d H:i')])->all();
        return [['employee' => $e->label(), 'punches' => $rows], $e->no.' '.count($rows).'件'];
    }

    private static function timesheet(array $a): array
    {
        $e = self::employee((string) $a['employee']);
        $m = Attendance::month($e, self::ym($a['ym'] ?? null));
        return [['employee' => $e->label(), 'ym' => $m['ym'], 'closed' => $m['closed'], 'unit' => 'minutes', 'sum' => $m['sum'], 'month_issues' => $m['month_issues'],
            'days' => array_map([self::class, 'dayRow'], $m['days'])], $e->no.' '.$m['ym']];
    }

    private static function summary(array $a): array
    {
        $ym = self::ym($a['ym'] ?? null);
        $rows = Employee::with('department')->orderBy('no')->get()->map(fn ($e) => Attendance::month($e, $ym))->filter(fn ($m) => $m['days'] !== [])
            ->map(fn ($m) => ['employee' => $m['employee']->label(), 'department' => $m['employee']->department?->name] + $m['sum'] + ['month_issues' => $m['month_issues']])->values()->all();
        return [['ym' => $ym, 'closed' => MonthClose::where('ym', $ym)->where('closed', true)->exists(), 'unit' => 'minutes', 'employees' => $rows], $ym.' '.count($rows).'人'];
    }

    private static function issues(array $a): array
    {
        $ym = self::ym($a['ym'] ?? null);
        $emps = isset($a['employee']) && $a['employee'] !== '' ? collect([self::employee((string) $a['employee'])]) : Employee::where('status', '!=', 'retired')->orderBy('no')->get();
        $out = [];
        foreach ($emps as $e) {
            $m = Attendance::month($e, $ym);
            foreach ($m['month_issues'] as $t) {
                $out[] = ['employee' => $e->label(), 'date' => null, 'issue' => $t];
            }
            foreach ($m['days'] as $d) {
                foreach ($d['issues'] as $t) {
                    $out[] = ['employee' => $e->label(), 'date' => $d['date'], 'issue' => $t];
                }
            }
        }
        $pending = AttendanceRequest::where('status', 'submitted')->whereDate('date', '>=', $ym.'-01')->whereDate('date', '<=', $ym.'-31')->count();
        return [['ym' => $ym, 'issues' => $out, 'pending_requests_in_month' => $pending], $ym.' '.count($out).'件'];
    }

    private static function requests(array $a): array
    {
        $limit = max(1, min((int) ($a['limit'] ?? 50), 200));
        $st = array_filter(array_map('trim', explode(',', (string) ($a['status'] ?? ''))));
        foreach ($st as $s) {
            if (! isset(AttendanceRequest::STATUSES[$s])) {
                throw new RuntimeException("状態「{$s}」はありません。");
            }
        }
        $rows = AttendanceRequest::with(['employee', 'approver'])
            ->when($st, fn ($w) => $w->whereIn('status', $st))
            ->when(($a['type'] ?? '') !== '', fn ($w) => $w->where('type', $a['type']))
            ->when(($a['employee'] ?? '') !== '', fn ($w) => $w->where('employee_id', self::employee((string) $a['employee'])->id))
            ->when(($a['from'] ?? '') !== '', fn ($w) => $w->whereDate('date', '>=', self::date((string) $a['from'])))
            ->when(($a['to'] ?? '') !== '', fn ($w) => $w->whereDate('date', '<=', self::date((string) $a['to'])))
            ->orderByDesc('id')->limit($limit)->get()->map(fn ($r) => self::brief($r))->all();
        return [['requests' => $rows], count($rows).'件'];
    }

    private static function request(array $a): array
    {
        $r = self::findRequest((string) $a['request']);
        $events = $r->events()->get()->map(fn ($e) => ['at' => $e->at->format('Y-m-d H:i'), 'type' => $e->type, 'summary' => $e->summary, 'body' => $e->body, 'by' => $e->by])->all();
        return [self::brief($r) + ['events' => $events], $r->no];
    }

    private static function queue(): array
    {
        $wait = AttendanceRequest::with(['employee', 'approver'])->where('status', 'submitted')->orderBy('submitted_at')->get()
            ->map(fn ($r) => self::brief($r) + ['waiting_for' => $r->approver?->name ?? '責任者の役割の人', 'waiting_days' => (int) $r->submitted_at?->diffInDays(now())])->all();
        $back = AttendanceRequest::with('employee')->where('status', 'rejected')->orderByDesc('updated_at')->get()
            ->map(fn ($r) => self::brief($r) + ['waiting_for' => '本人（'.$r->employee?->name.'）'])->all();
        return [['approval_waiting' => $wait, 'rejected_waiting_owner' => $back], count($wait).'件・差し戻し'.count($back).'件'];
    }

    private static function leave(array $a): array
    {
        $e = self::employee((string) $a['employee']);
        $grants = $e->leaveGrants()->orderBy('granted_on')->get()->map(fn ($g) => ['granted_on' => $g->granted_on->toDateString(), 'days' => (float) $g->days,
            'expires_on' => $g->expires_on->toDateString(), 'note' => $g->note])->all();
        $used = AttendanceRequest::where('employee_id', $e->id)->where('type', 'leave')->where('status', 'approved')->orderBy('date')->get()
            ->filter(fn ($r) => $r->paidDays() > 0)->map(fn ($r) => ['date' => $r->date->toDateString(), 'kind' => $r->detail(), 'days' => $r->paidDays()])->values()->all();
        return [['employee' => $e->label(), 'grants' => $grants, 'used' => $used] + LeaveBalance::summary($e), $e->no];
    }

    private static function audit(array $a): array
    {
        $limit = max(1, min((int) ($a['limit'] ?? 100), 500));
        $rows = AuditLog::query()
            ->when(($a['from'] ?? '') !== '', fn ($w) => $w->where('at', '>=', self::date((string) $a['from']).' 00:00:00'))
            ->when(($a['to'] ?? '') !== '', fn ($w) => $w->where('at', '<=', self::date((string) $a['to']).' 23:59:59'))
            ->when(($a['action'] ?? '') !== '', fn ($w) => $w->where('action', $a['action']))
            ->orderByDesc('at')->orderByDesc('id')->limit($limit)->get()
            ->map(fn ($l) => ['at' => $l->at->format('Y-m-d H:i:s'), 'actor' => $l->actor, 'who' => $l->user_name, 'action' => $l->action, 'summary' => $l->summary])->all();
        return [['logs' => $rows], count($rows).'件'];
    }

    // ---------------------------------------------------------------- 点検・メモ・下書き

    private static function check(array $a): array
    {
        $r = self::findRequest((string) $a['request']);
        $f = [];
        foreach ($r->problems() as $p) {
            $f[] = ['kind' => in_array($r->status, ['draft', 'rejected'], true) ? '申請する前に足りない' : '確かめてほしい', 'detail' => $p];
        }
        $dups = AttendanceRequest::where('employee_id', $r->employee_id)->where('type', $r->type)->whereDate('date', $r->date)->where('id', '!=', $r->id)
            ->whereIn('status', ['draft', 'submitted', 'approved'])->get();
        foreach ($dups as $d) {
            $f[] = ['kind' => '確かめてほしい', 'detail' => '同じ日の同じ種類の申請がほかにもあります: '.$d->no.'（'.AttendanceRequest::statusLabel($d->status).'・'.$d->detail().'）'];
        }
        $day = Attendance::day($r->employee, $r->date->toDateString());
        if ($r->type === 'leave' && $day['first_in']) {
            $f[] = ['kind' => '確かめてほしい', 'detail' => '休暇の日に打刻があります（出勤 '.$day['first_in'].'）'];
        }
        if ($r->type === 'holiday_work' && $day['kind'] === 'work') {
            $f[] = ['kind' => '確かめてほしい', 'detail' => 'この日は出勤日です（休日出勤の申請でよいか）'];
        }
        return [['request' => self::brief($r), 'findings' => $f, 'day' => self::dayRow($day),
            'note' => '結果は決めつけずに、確かめてほしいこととして利用者に伝えてください。'], $r->no.' '.count($f).'件'];
    }

    private static function note(array $a, string $client): array
    {
        $r = self::findRequest((string) $a['request']);
        $ev = $r->events()->create(['at' => now(), 'type' => 'ai', 'summary' => 'AIのメモ: '.mb_substr((string) $a['summary'], 0, 200),
            'body' => isset($a['body']) ? mb_substr((string) $a['body'], 0, 4000) : null, 'by' => $client]);
        return [['ok' => true, 'request' => $r->no, 'event_id' => $ev->id], $r->no];
    }

    private static function draft(array $a, string $client): array
    {
        $e = self::employee((string) $a['employee']);
        if (! isset(AttendanceRequest::TYPES[$a['type'] ?? ''])) {
            throw new RuntimeException('種類は punch_fix・overtime・leave・holiday_work のどれかです。');
        }
        $date = self::date((string) $a['date']);
        if (MonthClose::isClosed($date)) {
            throw new RuntimeException(substr($date, 0, 7).' は締めてあるので、下書きを作れません。');
        }
        $r = AttendanceRequest::create(['employee_id' => $e->id, 'type' => $a['type'], 'date' => $date, 'status' => 'draft', 'drafted_by_ai' => true,
            'punch_type' => $a['punch_type'] ?? null, 'punch_time' => $a['punch_time'] ?? null, 'target_punch_id' => $a['target_punch_id'] ?? null,
            'start_time' => $a['start_time'] ?? null, 'end_time' => $a['end_time'] ?? null, 'leave_kind' => $a['leave_kind'] ?? null,
            'reason' => $a['reason'] ?? null]);
        $r->addEvent('ai', 'AI が下書きを作った（'.$client.'）', null, ['by' => $client, 'body' => '見たもの: '.mb_substr((string) $a['source'], 0, 1000)]);
        return [['ok' => true, 'request' => self::brief($r->fresh()), 'before_submit' => $r->problems(),
            'note' => '本人が画面で中身を確かめて申請します。before_submit は申請する前に足りないものです。'], $r->no];
    }
}
