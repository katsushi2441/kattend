<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\MonthClose;
use App\Models\Punch;
use App\Models\User;

/**
 * ブラウザの打刻（2026-12-23）。時刻はサーバーの時計（秒まで・丸めない）。
 * いまの状態で押せる打刻だけ通す: 勤務前・退勤後 → 出勤／勤務中 → 退勤・休憩開始／休憩中 → 休憩終了。
 */
class PunchService
{
    public const STATES = ['off' => '勤務前・退勤後', 'working' => '勤務中', 'break' => '休憩中'];

    public static function state(Employee $e): string
    {
        [$ws, $we] = Attendance::window(Attendance::workDate(null, $e), $e);
        $last = Punch::valid()->where('employee_id', $e->id)->where('at', '>=', $ws)->where('at', '<', $we)->orderByDesc('at')->orderByDesc('id')->first();
        return match ($last?->type) {
            'in', 'break_end' => 'working',
            'break_start' => 'break',
            default => 'off',
        };
    }

    public static function allowed(string $state): array
    {
        return match ($state) {
            'working' => ['out', 'break_start'],
            'break' => ['break_end'],
            default => ['in'],
        };
    }

    public static function punch(Employee $e, string $type, User $by, ?string $ip = null): Punch
    {
        if (! isset(Punch::TYPES[$type])) {
            throw new \DomainException('打刻の種類がありません。');
        }
        if ($by->employee_id !== $e->id) {
            throw new \DomainException('打刻できるのは本人だけです。');
        }
        if ($e->status !== 'active') {
            throw new \DomainException('在籍していない社員は打刻できません。');
        }
        if (MonthClose::isClosed(Attendance::workDate(null, $e))) {
            throw new \DomainException('この月は締めてあるので打刻できません。管理者に伝えてください。');
        }
        $state = self::state($e);
        if (! in_array($type, self::allowed($state), true)) {
            throw new \DomainException('いまは「'.Punch::typeLabel($type).'」を押せません（'.self::STATES[$state].'）。');
        }
        $p = Punch::create(['employee_id' => $e->id, 'at' => now(), 'type' => $type, 'source' => 'web', 'by_user_id' => $by->id, 'ip' => $ip]);
        AuditLog::note('punch', $e->label().' '.Punch::typeLabel($type).' '.$p->at->format('Y-m-d H:i:s'), $by, 'punch:'.$p->id);
        return $p;
    }
}
