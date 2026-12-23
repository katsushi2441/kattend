<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 日ごとの予定（勤務パターンと違う日だけ）。kind: work=出勤日 holiday=所定休日 legal_holiday=法定休日 */
class Schedule extends Model
{
    protected $guarded = [];

    public const KINDS = ['work' => '出勤日', 'holiday' => '所定休日', 'legal_holiday' => '法定休日'];

    protected function casts(): array { return ['date' => 'date']; }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
