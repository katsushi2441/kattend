<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 勤務パターン（始業・終業・休憩・所定の勤務日・法定休日の曜日）。所定の時間は 終業−始業−休憩 */
class WorkPattern extends Model
{
    protected $guarded = [];

    public const DOW = ['日', '月', '火', '水', '木', '金', '土'];

    protected function casts(): array { return ['active' => 'boolean']; }

    public function workdayList(): array
    {
        return array_values(array_map('intval', array_filter(explode(',', (string) $this->workdays), fn ($v) => $v !== '')));
    }

    public function scheduledMinutes(): int
    {
        return max(0, self::span($this->start_time, $this->end_time) - (int) $this->break_minutes);
    }

    /** 始業から終業までの分（終業が始業より前なら、日をまたぐ夜勤として数える） */
    public static function span(?string $start, ?string $end): int
    {
        $d = self::toMin($end) - self::toMin($start);
        return $d < 0 ? $d + 1440 : $d;
    }

    public static function toMin(?string $hm): int
    {
        if (! $hm || ! preg_match('/^(\d{1,2}):(\d{2})$/', $hm, $m)) {
            return 0;
        }
        return (int) $m[1] * 60 + (int) $m[2];
    }

    /** この勤務パターンの1日の区切り（空なら .env の KATTEND_DAY_START） */
    public function dayStart(): string
    {
        return $this->day_start ?: (string) config('kattend.day_start', '05:00');
    }

    /** 1日の区切りが、始業から終業までのあいだに入っているか（入っていると、勤務が2つの日に分かれてしまう） */
    public static function boundaryInside(?string $start, ?string $end, string $boundary): bool
    {
        $s = self::toMin($start);
        $len = self::span($start, $end);
        $off = (self::toMin($boundary) - $s + 1440) % 1440;
        return $off > 0 && $off < $len;
    }

    public function label(): string
    {
        $days = implode('', array_map(fn ($d) => self::DOW[$d] ?? '', $this->workdayList()));
        return "{$this->name}（{$this->start_time}〜{$this->end_time}・休憩{$this->break_minutes}分・{$days}）";
    }
}
