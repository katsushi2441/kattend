<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 申請の記録（申請・承認・差し戻し・AIのメモ）。消さない */
class RequestEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['at' => 'datetime']; }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('申請の記録は書き換えられません。'));
        static::deleting(fn () => throw new \DomainException('申請の記録は削除できません。'));
    }

    public function request(): BelongsTo { return $this->belongsTo(AttendanceRequest::class, 'attendance_request_id'); }
}
