<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Services\PayrollCsv;

/** 給与ソフト向けの CSV を出す（管理者だけ）。出したことを記録に残す */
class CsvController extends Controller
{
    public function __invoke(string $ym, string $kind)
    {
        $u = auth()->user();
        abort_unless($u?->isAdmin(), 403);
        $csv = PayrollCsv::build($ym, Employee::pluck('id')->all(), $kind);
        AuditLog::note('csv', $ym.' の給与ソフト向け CSV（'.($kind === 'daily' ? '日ごと' : '月の合計').'）を出した', $u, 'month:'.$ym);
        return response($csv, 200, ['Content-Type' => 'text/csv; charset=Shift_JIS',
            'Content-Disposition' => 'attachment; filename="kattend_'.$ym.'_'.$kind.'.csv"']);
    }
}
