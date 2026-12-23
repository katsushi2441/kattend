<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * アカウント（ログインする権利）。社員マスタ（Employee）とは別に持つ（kvgw と同じ）。
 * 役割: staff=担当（自分の打刻・申請）／chief=責任者（部署の人の勤怠を見る・承認）／admin=管理者（全員・設定・月の締め・CSV）
 * アカウントは消さない（使うを外す）。
 */
class User extends Authenticatable implements FilamentUser, HasName
{
    use Notifiable;

    protected $attributes = ['role' => 'staff', 'active' => true, 'must_change_password' => false];

    protected $fillable = ['name', 'login_id', 'email', 'password', 'role', 'employee_id', 'active', 'must_change_password', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    public const ROLES = ['staff' => '担当', 'chief' => '責任者', 'admin' => '管理者'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'last_login_at' => 'datetime', 'password' => 'hashed', 'active' => 'boolean', 'must_change_password' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \DomainException('アカウントは削除できません。「使う」を外してください。'));
        // 本人がパスワードを変えたら「発行したまま」の印を外す（管理者が発行するときは印も一緒に付けるので外れない）
        static::saving(function (User $u) {
            if ($u->exists && $u->isDirty('password') && ! $u->isDirty('must_change_password')) {
                $u->must_change_password = false;
            }
        });
        static::created(fn (User $u) => auth()->check() ? AuditLog::note('account', 'アカウントを作った: '.$u->login_id.'（'.$u->roleLabel().'）', null, 'user:'.$u->id) : null);
        static::updated(function (User $u) {
            $ch = array_intersect(array_keys($u->getChanges()), ['login_id', 'email', 'role', 'active', 'employee_id']);
            if (auth()->check() && $ch) {
                AuditLog::note('account', 'アカウントを直した: '.$u->login_id.'（'.implode('・', $ch).'）', null, 'user:'.$u->id);
            }
        });
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }

    public function getFilamentName(): string { return (string) $this->name; }

    /** 管理者: 役割が管理者の人と、.env の KATTEND_ADMIN_EMAILS に載っている人（最初の1人を作るため） */
    public function isAdmin(): bool
    {
        return $this->role === 'admin' || ($this->email && in_array(strtolower($this->email), array_map('strtolower', (array) config('kattend.admin_emails', [])), true));
    }

    public function isChief(): bool { return $this->role === 'chief' || $this->isAdmin(); }

    public function roleLabel(): string { return $this->isAdmin() ? self::ROLES['admin'] : (self::ROLES[$this->role] ?? $this->role); }

    /** 勤怠を見られる社員の id（担当=自分だけ／責任者=自分の部署と、責任者として受け持つ部署／管理者=全員） */
    public function visibleEmployeeIds(): array
    {
        if ($this->isAdmin()) {
            return Employee::pluck('id')->all();
        }
        $ids = $this->employee_id ? [$this->employee_id] : [];
        if ($this->role === 'chief' && $this->employee) {
            $depts = Department::where('manager_employee_id', $this->employee_id)->pluck('id')->all();
            if ($this->employee->department_id) {
                $depts[] = $this->employee->department_id;
            }
            $ids = array_merge($ids, Employee::whereIn('department_id', $depts)->pluck('id')->all());
        }
        return array_values(array_unique($ids));
    }

    public function canSeeEmployee(int $employeeId): bool { return in_array($employeeId, $this->visibleEmployeeIds(), true); }

    /** 入れる人: 使える（active）アカウントで、社員が退職していない人 */
    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->active && (! $this->employee || $this->employee->status !== 'retired');
    }
}
