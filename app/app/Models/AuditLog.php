<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 記録（だれが・いつ・何をしたか）。書き換えも削除もしない */
class AuditLog extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['at' => 'datetime']; }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('記録は書き換えられません。'));
        static::deleting(fn () => throw new \DomainException('記録は削除できません。'));
    }

    public static function note(string $action, string $summary, ?User $by = null, ?string $target = null, string $actor = 'user'): self
    {
        $by ??= auth()->user();
        return self::create(['at' => now(), 'actor' => $actor, 'user_id' => $by?->id, 'user_name' => $by?->name ?? ($actor === 'ai' ? 'AI' : null),
            'action' => $action, 'target' => $target, 'summary' => mb_substr($summary, 0, 500), 'ip' => app()->runningInConsole() ? null : request()->ip()]);
    }
}
