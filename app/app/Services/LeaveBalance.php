<?php

namespace App\Services;

use App\Models\AttendanceRequest;
use App\Models\Employee;
use App\Models\LeaveGrant;

/**
 * 有給休暇の残り（2026-12-23）。付与（leave_grants）から、使った日（休暇の申請）を古い付与から順に引く。
 * 使った日に有効な付与（付与日 ≦ 使った日 ≦ 期限）から引き、期限が過ぎた付与の残りは消える。
 * 何日付与するかは会社が決めて入れる（このシステムは付与の日数を自動で決めない）。
 */
class LeaveBalance
{
    /**
     * @param  bool  $includePending  申請中の休暇も使ったものとして数える（申請の点検で、二重に使わないように）
     */
    public static function remaining(Employee $e, string $asOf, ?int $excludeRequestId = null, bool $includePending = true): float
    {
        $grants = LeaveGrant::where('employee_id', $e->id)->orderBy('granted_on')->orderBy('id')->get()
            ->map(fn ($g) => ['from' => $g->granted_on->toDateString(), 'to' => $g->expires_on->toDateString(), 'left' => (float) $g->days])->all();
        $uses = AttendanceRequest::where('employee_id', $e->id)->where('type', 'leave')
            ->whereIn('status', $includePending ? ['approved', 'submitted'] : ['approved'])
            ->when($excludeRequestId, fn ($q) => $q->where('id', '!=', $excludeRequestId))
            ->orderBy('date')->orderBy('id')->get();
        foreach ($uses as $u) {
            $need = $u->paidDays();
            $d = $u->date->toDateString();
            foreach ($grants as &$g) {
                if ($need <= 0) {
                    break;
                }
                if ($g['from'] <= $d && $d <= $g['to'] && $g['left'] > 0) {
                    $take = min($g['left'], $need);
                    $g['left'] -= $take;
                    $need -= $take;
                }
            }
            unset($g);
        }
        $left = 0.0;
        foreach ($grants as $g) {
            if ($g['from'] <= $asOf && $asOf <= $g['to']) {
                $left += $g['left'];
            }
        }
        return round($left, 1);
    }

    /** 付与の合計・使った日数（承認済み）・残り（承認済みだけで数える） */
    public static function summary(Employee $e, ?string $asOf = null): array
    {
        $asOf ??= today()->toDateString();
        $granted = (float) LeaveGrant::where('employee_id', $e->id)->whereDate('granted_on', '<=', $asOf)->whereDate('expires_on', '>=', $asOf)->sum('days');
        $used = AttendanceRequest::where('employee_id', $e->id)->where('type', 'leave')->where('status', 'approved')->get()->sum(fn ($r) => $r->paidDays());
        return ['granted_valid' => round($granted, 1), 'used_total' => round((float) $used, 1), 'remaining' => self::remaining($e, $asOf, null, false)];
    }
}
