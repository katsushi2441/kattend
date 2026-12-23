<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 部署。責任者（manager_employee_id）を1人持つ。その人のアカウントに、部署の人の申請の承認待ちが並ぶ */
class Department extends Model
{
    protected $guarded = [];

    public function manager(): BelongsTo { return $this->belongsTo(Employee::class, 'manager_employee_id'); }

    public function employees(): HasMany { return $this->hasMany(Employee::class); }
}
