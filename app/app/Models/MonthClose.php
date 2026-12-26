<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * 月の締め。締めた月は、打刻・打刻の修正・申請と承認ができない。
 * 締めるのも解除するのも管理者だけ。解除には理由が要り、締め・解除はどちらも記録（audit_logs）に残る。
 */
class MonthClose extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['closed' => 'boolean', 'closed_at' => 'datetime']; }

    public static function isClosed(string $date): bool
    {
        return self::where('ym', substr($date, 0, 7))->where('closed', true)->exists();
    }

    public static function close(string $ym, User $by): void
    {
        if (! $by->isAdmin()) {
            throw new \DomainException('月を締められるのは管理者だけです。');
        }
        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            throw new \DomainException('月は 2026-12 の形で選んでください。');
        }
        if (self::where('ym', $ym)->where('closed', true)->exists()) {
            throw new \DomainException($ym.' はもう締めてあります。');
        }
        $pending = AttendanceRequest::where('status', 'submitted')->whereDate('date', '>=', $ym.'-01')->whereDate('date', '<=', $ym.'-31')->count();
        if ($pending > 0) {
            throw new \DomainException($ym.' の日付の申請が '.$pending.' 件、承認待ちのままです。承認か差し戻しを済ませてから締めてください。');
        }
        DB::transaction(function () use ($ym, $by) {
            self::updateOrCreate(['ym' => $ym], ['closed' => true, 'closed_at' => now(), 'closed_by' => $by->id]);
            AuditLog::note('close', $ym.' を締めた', $by, 'month:'.$ym);
        });
    }

    public static function reopen(string $ym, User $by, string $reason): void
    {
        if (! $by->isAdmin()) {
            throw new \DomainException('締めを解除できるのは管理者だけです。');
        }
        if (trim($reason) === '') {
            throw new \DomainException('解除する理由を書いてください。');
        }
        $m = self::where('ym', $ym)->where('closed', true)->first();
        if (! $m) {
            throw new \DomainException($ym.' は締めていません。');
        }
        DB::transaction(function () use ($m, $ym, $by, $reason) {
            $m->forceFill(['closed' => false])->save();
            AuditLog::note('reopen', $ym.' の締めを解除した: '.$reason, $by, 'month:'.$ym);
        });
    }
}
