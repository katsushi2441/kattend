<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 有給休暇の付与。使った日数は承認された休暇の申請から数える（Services\LeaveBalance） */
class LeaveGrant extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['granted_on' => 'date', 'expires_on' => 'date', 'days' => 'float']; }

    protected static function booted(): void
    {
        static::creating(fn (LeaveGrant $g) => $g->by_user_id ??= auth()->id());
        static::created(fn (LeaveGrant $g) => auth()->check() ? AuditLog::note('leave_grant', '有給休暇を付与した: '.$g->employee?->label().' '.$g->days.'日（'.$g->granted_on->toDateString().'〜'.$g->expires_on->toDateString().'）', null, 'employee:'.$g->employee_id) : null);
        static::updating(fn () => throw new \DomainException('付与は直せません。マイナスの日数で付与し直してください。'));
        static::deleting(fn () => throw new \DomainException('付与は削除できません。'));
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
