<?php

namespace App\Services;

use App\Models\Employee;

/**
 * 給与ソフト向けの CSV（2026-12-23）。文字コードは Shift_JIS（CP932）、1行目は見出し。時間は分（丸めない）。
 *  - month: 社員ごと1行（月の合計）
 *  - daily: 社員×日ごと1行
 */
class PayrollCsv
{
    public const MONTH_HEAD = ['社員番号', '氏名', '部署', '所定勤務日数', '出勤日数', '休日出勤日数', '有給休暇（日）', '欠勤日数', '遅刻回数', '早退回数',
        '所定時間（分）', '実労働（分）', '所定外（分）', '1日8時間超（分）', '深夜（分）', '法定休日（分）', '要確認の件数'];

    public const DAILY_HEAD = ['社員番号', '氏名', '日付', '曜日', '日の種類', '出勤', '退勤', '休憩（分）', '実労働（分）', '所定外（分）', '1日8時間超（分）',
        '深夜（分）', '法定休日（分）', '遅刻（分）', '早退（分）', '休暇', '要確認'];

    public static function employees(array $ids)
    {
        return Employee::with(['department', 'workPattern'])->whereIn('id', $ids)->orderBy('no')->get();
    }

    public static function build(string $ym, array $employeeIds, string $kind = 'month'): string
    {
        $rows = [$kind === 'daily' ? self::DAILY_HEAD : self::MONTH_HEAD];
        $kinds = ['work' => '出勤日', 'holiday' => '所定休日', 'legal_holiday' => '法定休日'];
        foreach (self::employees($employeeIds) as $e) {
            $m = Attendance::month($e, $ym);
            if ($kind === 'daily') {
                foreach ($m['days'] as $d) {
                    $rows[] = [$e->no, $e->name, $d['date'], $d['dow'], $kinds[$d['kind']] ?? $d['kind'], $d['first_in'] ?? '', $d['last_out'] ?? '', $d['break'], $d['work'],
                        $d['overtime'], $d['over8'], $d['night'], $d['legal_holiday'], $d['late'], $d['early'], implode('・', $d['leaves']), implode('／', $d['issues'])];
                }
            } else {
                $s = $m['sum'];
                $rows[] = [$e->no, $e->name, $e->department?->name ?? '', $s['scheduled_days'], $s['worked_days'], $s['holiday_work_days'], $s['paid_days'], $s['absent_days'],
                    $s['late_count'], $s['early_count'], $s['scheduled'], $s['work'], $s['overtime'], $s['over8'], $s['night'], $s['legal_holiday'], $s['issues']];
            }
        }
        $fh = fopen('php://temp', 'r+');
        foreach ($rows as $r) {
            fputcsv($fh, $r, ',', '"', '');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        return mb_convert_encoding(str_replace("\n", "\r\n", $csv), 'SJIS-win', 'UTF-8');
    }
}
