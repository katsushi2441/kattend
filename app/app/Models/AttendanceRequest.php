<?php

namespace App\Models;

use App\Services\Attendance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 勤怠の申請（打刻の修正・残業・休暇・休日出勤）。2026-12-23
 * 状態: 下書き → 申請中（承認待ち）→ 承認済み ／ 申請中から差し戻し（本人が直して申請し直す）。申請中は本人が取り下げられる。
 * 承認するのは、部署の責任者（決まっていない・本人が責任者なら、責任者の役割の人か管理者）。自分の申請は自分で承認できない。
 * 締めた月の日付の申請は、申請も承認もできない。
 * 打刻の修正を承認すると、新しい打刻を足し、取り消す打刻に印を付ける（打刻の行は消さない）。
 */
class AttendanceRequest extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'drafted_by_ai' => false];

    public const TYPES = ['punch_fix' => '打刻の修正', 'overtime' => '残業', 'leave' => '休暇', 'holiday_work' => '休日出勤'];

    public const LEAVE_KINDS = ['paid' => '有給休暇（1日）', 'paid_am' => '有給休暇（午前）', 'paid_pm' => '有給休暇（午後）', 'special' => '特別休暇', 'absence' => '欠勤'];

    public const STATUSES = ['draft' => '下書き', 'submitted' => '申請中（承認待ち）', 'approved' => '承認済み', 'rejected' => '差し戻し'];

    public const STATUS_COLORS = ['draft' => 'gray', 'submitted' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];

    protected function casts(): array
    {
        return ['date' => 'date', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'drafted_by_ai' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $r) {
            $r->no = $r->no ?: self::nextNo();
        });
        static::deleting(function (self $r) {
            if ($r->status !== 'draft') {
                throw new \DomainException('申請したものは削除できません。');
            }
            $r->events()->getQuery()->toBase()->delete();
        });
    }

    public static function nextNo(): string
    {
        $y = now()->format('Y');
        $last = self::where('no', 'like', "AT-$y-%")->orderByDesc('no')->value('no');
        return sprintf('AT-%s-%04d', $y, $last ? ((int) substr($last, -4)) + 1 : 1);
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }

    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approver_user_id'); }

    public function approvedByUser(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    public function events(): HasMany { return $this->hasMany(RequestEvent::class)->orderByDesc('at')->orderByDesc('id'); }

    public static function statusLabel(?string $s): string { return self::STATUSES[$s] ?? (string) $s; }

    public static function typeLabel(?string $t): string { return self::TYPES[$t] ?? (string) $t; }

    /** 一覧に出す中身のひとこと */
    public function detail(): string
    {
        return match ($this->type) {
            'punch_fix' => Punch::typeLabel($this->punch_type).'を '.$this->punch_time.' に'.($this->target_punch_id ? '直す' : '足す'),
            'overtime', 'holiday_work' => $this->start_time.'〜'.$this->end_time,
            'leave' => self::LEAVE_KINDS[$this->leave_kind] ?? (string) $this->leave_kind,
            default => '',
        };
    }

    /** 有給を何日使うか（休暇の申請だけ） */
    public function paidDays(): float
    {
        return match ($this->type === 'leave' ? $this->leave_kind : null) {
            'paid' => 1.0, 'paid_am', 'paid_pm' => 0.5, default => 0.0,
        };
    }

    public function addEvent(string $type, string $summary, ?User $by = null, array $extra = []): RequestEvent
    {
        return $this->events()->create(array_merge(['at' => now(), 'type' => $type, 'summary' => mb_substr($summary, 0, 250),
            'by_id' => $by?->id, 'by' => $by?->name], $extra));
    }

    // ---- だれが何をできるか ----

    public function isOwn(User $u): bool { return $u->employee_id !== null && $u->employee_id === $this->employee_id; }

    public function canView(User $u): bool { return $this->isOwn($u) || $u->isAdmin() || $this->isApproverOf($u) || $u->canSeeEmployee((int) $this->employee_id); }

    public function canEdit(User $u): bool { return $this->isOwn($u) && in_array($this->status, ['draft', 'rejected'], true); }

    public function isApproverOf(User $u): bool
    {
        if ($this->isOwn($u)) {
            return false;   // 自分の申請は自分で承認できない（管理者でも）
        }
        if ($u->isAdmin()) {
            return true;
        }
        if ($this->approver_user_id) {
            return $u->id === $this->approver_user_id;
        }
        return $u->role === 'chief';
    }

    public function canSubmit(User $u): bool { return $this->canEdit($u); }

    public function canWithdraw(User $u): bool { return $this->isOwn($u) && $this->status === 'submitted'; }

    public function canApprove(User $u): bool { return $this->status === 'submitted' && $this->isApproverOf($u); }

    public function canReject(User $u): bool { return $this->canApprove($u); }

    /** 申請する前に足りないもの（空なら申請できる） */
    public function problems(): array
    {
        $p = [];
        $d = $this->date?->toDateString();
        if (! $d) {
            return ['日付が入っていません。'];
        }
        if (MonthClose::isClosed($d)) {
            $p[] = substr($d, 0, 7).' は締めてあります。管理者に締めの解除を頼んでください。';
        }
        $hm = fn ($v) => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v);
        switch ($this->type) {
            case 'punch_fix':
                if (! isset(Punch::TYPES[$this->punch_type])) {
                    $p[] = 'どの打刻を直すか（出勤・退勤・休憩開始・休憩終了）を選んでください。';
                }
                if (! $hm($this->punch_time)) {
                    $p[] = '正しい時刻を 09:00 の形で入れてください。';
                }
                if ($this->date->isAfter(today())) {
                    $p[] = '先の日付の打刻は直せません。';
                }
                if ($this->target_punch_id) {
                    $t = Punch::find($this->target_punch_id);
                    if (! $t || $t->employee_id !== $this->employee_id || $t->voided_at || Attendance::workDate($t->at, $this->employee) !== $d) {
                        $p[] = '直す打刻が見つかりません（すでに取り消されているか、別の日・別の人の打刻です）。';
                    }
                }
                break;
            case 'overtime':
            case 'holiday_work':
                if (! $hm($this->start_time) || ! $hm($this->end_time)) {
                    $p[] = '始まりと終わりの時刻を 18:00 の形で入れてください。';
                }
                break;
            case 'leave':
                if (! isset(self::LEAVE_KINDS[$this->leave_kind])) {
                    $p[] = '休暇の種類を選んでください。';
                } elseif ($this->paidDays() > 0) {
                    $left = \App\Services\LeaveBalance::remaining($this->employee, $d, $this->id);
                    $same = self::where('employee_id', $this->employee_id)->where('type', 'leave')->whereIn('status', ['submitted', 'approved'])
                        ->whereDate('date', $d)->where('id', '!=', $this->id ?? 0)->get();
                    $full = $this->leave_kind === 'paid' || $same->contains(fn ($r) => in_array($r->leave_kind, ['paid', 'special', 'absence', $this->leave_kind], true));
                    if ($same->isNotEmpty() && $full) {
                        $p[] = '同じ日に、ほかの休暇の申請（'.$same->pluck('no')->implode('・').'）があります。有給休暇が二重に引かれるので、確かめてください。';
                    }
                    if (Attendance::plan($this->employee, $d)['kind'] !== 'work') {
                        $p[] = 'この日は休日です。働く日ではないので、有給休暇は使えません（出勤日に変えるときは、先に「予定」を入れてください）。';
                    }
                    if ($left < $this->paidDays()) {
                        $p[] = '有給休暇の残りが足りません（残り '.$left.' 日）。';
                    }
                }
                break;
            default:
                $p[] = '申請の種類がありません。';
        }
        if (trim((string) $this->reason) === '' && in_array($this->type, ['punch_fix', 'overtime', 'holiday_work'], true)) {
            $p[] = '理由を書いてください。';
        }
        return $p;
    }

    private function move(string $to, string $summary, User $by, array $fill = [], ?string $body = null): void
    {
        $from = $this->status;
        $this->forceFill(array_merge(['status' => $to], $fill))->save();
        $this->addEvent('status', $summary, $by, ['from_status' => $from, 'to_status' => $to, 'body' => $body]);
    }

    private function deny(bool $ok, string $what): void
    {
        if (! $ok) {
            throw new \DomainException('この申請は、いまは「'.$what.'」できません（状態: '.self::statusLabel($this->status).'）。');
        }
    }

    public function submit(User $by): void
    {
        $this->deny($this->canSubmit($by), '申請');
        if ($p = $this->problems()) {
            throw new \DomainException("申請できません。\n".implode("\n", $p));
        }
        DB::transaction(function () use ($by) {
            $this->move('submitted', $this->status === 'rejected' ? '直して申請し直した' : '申請した', $by, [
                'approver_user_id' => $this->employee->approverUser()?->id, 'submitted_at' => now(), 'reject_reason' => null]);
        });
    }

    public function withdraw(User $by): void
    {
        $this->deny($this->canWithdraw($by), '取り下げ');
        DB::transaction(fn () => $this->move('draft', '申請を取り下げた', $by, ['submitted_at' => null]));
    }

    public function approve(User $by, string $comment = ''): void
    {
        $this->deny($this->canApprove($by), '承認');
        if (MonthClose::isClosed($this->date->toDateString())) {
            throw new \DomainException($this->date->format('Y-m').' は締めてあるので承認できません。管理者に締めの解除を頼んでください。');
        }
        if ($this->type === 'leave' && ($p = $this->problems())) {
            throw new \DomainException("承認できません。\n".implode("\n", $p));
        }
        DB::transaction(function () use ($by, $comment) {
            if ($this->type === 'punch_fix') {
                $at = Attendance::at($this->employee, $this->date->toDateString(), (string) $this->punch_time);
                $new = Punch::create(['employee_id' => $this->employee_id, 'at' => $at, 'type' => $this->punch_type, 'source' => 'correction',
                    'request_id' => $this->id, 'by_user_id' => $by->id]);
                if ($this->target_punch_id && ($old = Punch::find($this->target_punch_id))) {
                    $old->forceFill(['voided_at' => now(), 'voided_by_request_id' => $this->id])->save();
                }
                AuditLog::note('punch_fix', $this->employee->label().' '.$this->date->toDateString().' '.$this->detail().'（申請 '.$this->no.' を承認）', $by, 'punch:'.$new->id);
            }
            $this->move('approved', '承認した', $by, ['approved_by' => $by->id, 'approved_at' => now()], $comment ?: null);
            AuditLog::note('approve', '申請 '.$this->no.'（'.self::typeLabel($this->type).'・'.$this->employee->name.'・'.$this->date->toDateString().'）を承認した', $by, 'request:'.$this->id);
        });
    }

    public function reject(User $by, string $reason): void
    {
        $this->deny($this->canReject($by), '差し戻し');
        if (trim($reason) === '') {
            throw new \DomainException('差し戻す理由を書いてください。');
        }
        DB::transaction(fn () => $this->move('rejected', '差し戻した: '.$reason, $by, ['reject_reason' => mb_substr($reason, 0, 250)]));
    }
}
