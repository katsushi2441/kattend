<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 社員マスタ（kvgw の社員マスタと同じ項目）。アカウント（User）とは別に持つ。
 * 退職しても消さない。打刻・申請・休暇の記録がある社員は削除できない（在籍の状態を「退職」にする）。
 */
class Employee extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'active'];

    public const STATUSES = ['active' => '在籍', 'leave' => '休職', 'retired' => '退職'];

    protected function casts(): array { return ['joined_on' => 'date', 'left_on' => 'date']; }

    protected static function booted(): void
    {
        static::deleting(function (Employee $e) {
            if ($e->recordCount() > 0) {
                throw new \DomainException('記録（打刻・申請・休暇）がある社員は削除できません。在籍の状態を「退職」にしてください。');
            }
        });
        static::created(fn (Employee $e) => auth()->check() ? AuditLog::note('employee', '社員を登録した: '.$e->label(), null, 'employee:'.$e->id) : null);
        static::updated(function (Employee $e) {
            if (auth()->check() && ($ch = array_diff(array_keys($e->getChanges()), ['updated_at']))) {
                AuditLog::note('employee', '社員を直した: '.$e->label().'（'.implode('・', $ch).'）', null, 'employee:'.$e->id);
            }
        });
        static::deleted(fn (Employee $e) => auth()->check() ? AuditLog::note('employee', '社員を削除した（記録なし）: '.$e->label(), null, 'employee:'.$e->id) : null);
    }

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }

    public function workPattern(): BelongsTo { return $this->belongsTo(WorkPattern::class); }

    public function user(): HasOne { return $this->hasOne(User::class); }

    public function punches(): HasMany { return $this->hasMany(Punch::class); }

    public function requests(): HasMany { return $this->hasMany(AttendanceRequest::class); }

    public function leaveGrants(): HasMany { return $this->hasMany(LeaveGrant::class); }

    public function recordCount(): int
    {
        return Punch::where('employee_id', $this->id)->count() + AttendanceRequest::where('employee_id', $this->id)->count()
            + LeaveGrant::where('employee_id', $this->id)->count();
    }

    public function pattern(): WorkPattern
    {
        return $this->workPattern ?? WorkPattern::where('active', true)->orderBy('id')->first()
            ?? new WorkPattern(['name' => '既定', 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'workdays' => '1,2,3,4,5', 'legal_holiday_dow' => 0]);
    }

    /** この社員の申請を承認するアカウント（部署の責任者。本人が責任者なら無し＝責任者の役割の人か管理者が承認） */
    public function approverUser(): ?User
    {
        $mgr = $this->department?->manager_employee_id;
        if (! $mgr || $mgr === $this->id) {
            return null;
        }
        return User::where('employee_id', $mgr)->where('active', true)->first();
    }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? (string) $this->status; }

    public function label(): string { return "{$this->no} {$this->name}"; }
}
