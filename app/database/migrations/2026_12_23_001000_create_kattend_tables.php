<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kurage 勤怠管理（kattend）の表（2026-12-23）。
 * 社員マスタ（employees）とアカウント（users）は分けて持つ（kvgw と同じ考え方）:
 *   アカウントを持たない社員がいる・退職しても記録は残す・部署は人事の情報でログインの情報ではない。
 * 打刻（punches）は丸めない生データで、書き換えも削除もしない。直すときは申請を承認して、新しい打刻を足し、元の打刻に「取り消し」の印を付ける。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->unsignedBigInteger('manager_employee_id')->nullable();   // 責任者（この部署の申請を承認する人）
            $t->timestamps();
        });

        Schema::create('work_patterns', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('start_time', 5);              // 始業 09:00
            $t->string('end_time', 5);                // 終業 18:00
            $t->unsignedInteger('break_minutes')->default(60);
            $t->string('workdays', 20)->default('1,2,3,4,5');   // 所定の勤務日（0=日 … 6=土）
            $t->unsignedTinyInteger('legal_holiday_dow')->default(0);   // 法定休日の曜日（はじめは日曜）
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('no', 20)->unique();           // 社員番号
            $t->string('name');
            $t->string('kana')->nullable();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title')->nullable();          // 役職
            $t->string('email')->nullable()->unique();
            $t->date('joined_on')->nullable();
            $t->date('left_on')->nullable();
            $t->string('status', 10)->default('active');   // active=在籍 leave=休職 retired=退職
            $t->foreignId('work_pattern_id')->nullable()->constrained()->nullOnDelete();
            $t->text('note')->nullable();
            $t->timestamps();
        });

        // 日ごとの予定（勤務パターンと違う日だけ入れる。入っていない日は勤務パターンどおり）
        Schema::create('schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained();
            $t->date('date');
            $t->string('kind', 20);                   // work=出勤日 holiday=所定休日 legal_holiday=法定休日
            $t->string('start_time', 5)->nullable();
            $t->string('end_time', 5)->nullable();
            $t->unsignedInteger('break_minutes')->nullable();
            $t->string('memo')->nullable();
            $t->timestamps();
            $t->unique(['employee_id', 'date']);
        });

        Schema::create('punches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained();
            $t->dateTime('at');                       // 打刻の時刻（秒まで・丸めない）
            $t->string('type', 20);                   // in=出勤 out=退勤 break_start=休憩開始 break_end=休憩終了
            $t->string('source', 20)->default('web'); // web=ブラウザの打刻 correction=申請の承認で足した打刻
            $t->unsignedBigInteger('request_id')->nullable();
            $t->unsignedBigInteger('by_user_id')->nullable();
            $t->string('ip', 45)->nullable();
            $t->dateTime('voided_at')->nullable();    // 申請の承認で取り消した（行は消さない）
            $t->unsignedBigInteger('voided_by_request_id')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'at']);
        });

        Schema::create('attendance_requests', function (Blueprint $t) {
            $t->id();
            $t->string('no', 20)->unique();
            $t->foreignId('employee_id')->constrained();
            $t->string('type', 20);                   // punch_fix=打刻の修正 overtime=残業 leave=休暇 holiday_work=休日出勤
            $t->date('date');
            $t->string('punch_type', 20)->nullable(); // 打刻の修正: どの打刻か
            $t->string('punch_time', 5)->nullable();  // 打刻の修正: 正しい時刻
            $t->unsignedBigInteger('target_punch_id')->nullable();   // 打刻の修正: 取り消す打刻（無ければ足すだけ）
            $t->string('start_time', 5)->nullable();  // 残業・休日出勤の予定
            $t->string('end_time', 5)->nullable();
            $t->string('leave_kind', 20)->nullable(); // paid=有給(1日) paid_am=有給(午前) paid_pm=有給(午後) special=特別休暇 absence=欠勤
            $t->text('reason')->nullable();
            $t->string('status', 20)->default('draft');   // draft submitted approved rejected
            $t->unsignedBigInteger('approver_user_id')->nullable();
            $t->unsignedBigInteger('created_by_user_id')->nullable();
            $t->boolean('drafted_by_ai')->default(false);
            $t->dateTime('submitted_at')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->string('reject_reason')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'date']);
        });

        Schema::create('request_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attendance_request_id')->constrained();
            $t->dateTime('at');
            $t->string('type', 20);
            $t->string('summary');
            $t->text('body')->nullable();
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20)->nullable();
            $t->unsignedBigInteger('by_id')->nullable();
            $t->string('by')->nullable();
            $t->timestamps();
        });

        // 有給休暇の付与（使った日数は、承認された休暇の申請から数える）
        Schema::create('leave_grants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained();
            $t->date('granted_on');
            $t->decimal('days', 5, 1);
            $t->date('expires_on');
            $t->string('note')->nullable();
            $t->unsignedBigInteger('by_user_id')->nullable();
            $t->timestamps();
        });

        // 月の締め（締めた月は、打刻の修正・申請の承認ができない。解除は管理者が理由を書いて行う）
        Schema::create('month_closes', function (Blueprint $t) {
            $t->id();
            $t->string('ym', 7)->unique();            // 2026-12
            $t->boolean('closed')->default(true);
            $t->dateTime('closed_at')->nullable();
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->timestamps();
        });

        // 記録（打刻・申請の承認・締め・解除・社員とアカウントの変更・CSV の出力）。消さない
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->dateTime('at');
            $t->string('actor', 20)->default('user'); // user / ai / system
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('action', 40);
            $t->string('target')->nullable();
            $t->string('summary', 500);
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->index('at');
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'month_closes', 'leave_grants', 'request_events', 'attendance_requests', 'punches', 'schedules', 'employees', 'work_patterns', 'departments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
