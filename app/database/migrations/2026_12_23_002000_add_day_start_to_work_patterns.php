<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 勤務パターンごとの「1日の区切り」（2026-12-23）。夜勤（例 21:00〜翌06:00）が .env の区切り（既定 05:00）をまたぐと、
// 退勤が次の日に入ってしまうため。空なら .env の KATTEND_DAY_START を使う。
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_patterns', function (Blueprint $t) {
            $t->string('day_start', 5)->nullable()->after('legal_holiday_dow');
        });
    }

    public function down(): void
    {
        Schema::table('work_patterns', function (Blueprint $t) {
            $t->dropColumn('day_start');
        });
    }
};
