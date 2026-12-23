<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 打刻。丸めない生データ（秒まで）。書き換えも削除もしない。
 * 直すときは、打刻の修正の申請を承認すると、新しい打刻（source=correction）が足され、元の打刻に取り消しの印（voided_at）が付く。
 */
class Punch extends Model
{
    protected $guarded = [];

    protected $attributes = ['source' => 'web'];

    public const TYPES = ['in' => '出勤', 'out' => '退勤', 'break_start' => '休憩開始', 'break_end' => '休憩終了'];

    protected function casts(): array { return ['at' => 'datetime', 'voided_at' => 'datetime']; }

    protected static function booted(): void
    {
        static::updating(function (Punch $p) {
            $allowed = ['voided_at', 'voided_by_request_id', 'updated_at'];
            if (array_diff(array_keys($p->getDirty()), $allowed) || $p->getOriginal('voided_at')) {
                throw new \DomainException('打刻は書き換えられません。打刻の修正の申請で直します。');
            }
        });
        static::deleting(function () {
            throw new \DomainException('打刻は削除できません。');
        });
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }

    public function scopeValid($q) { return $q->whereNull('voided_at'); }

    public static function typeLabel(?string $t): string { return self::TYPES[$t] ?? (string) $t; }
}
