<?php

namespace Tests\Feature;

use App\Http\Controllers\OidcController;
use App\Mcp\Server;
use App\Models\AttendanceRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveGrant;
use App\Models\McpLog;
use App\Models\MonthClose;
use App\Models\Punch;
use App\Models\Schedule;
use App\Models\User;
use App\Models\WorkPattern;
use App\Services\Attendance;
use App\Services\LeaveBalance;
use App\Services\PayrollCsv;
use App\Services\PunchService;
use App\Support\LoginGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Kurage 勤怠管理の決まりの検証（2026-12-23） */
class KattendTest extends TestCase
{
    use RefreshDatabase;

    private WorkPattern $day;
    private Department $dept;
    private Employee $boss;
    private Employee $staff;
    private User $bossU;
    private User $staffU;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 12:00:00');
        $this->day = WorkPattern::create(['name' => '日勤', 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'workdays' => '1,2,3,4,5', 'legal_holiday_dow' => 0]);
        $this->dept = Department::create(['code' => 'A', 'name' => '営業部']);
        $this->boss = Employee::create(['no' => 'E1', 'name' => '責任 太郎', 'department_id' => $this->dept->id, 'work_pattern_id' => $this->day->id]);
        $this->staff = Employee::create(['no' => 'E2', 'name' => '担当 花子', 'department_id' => $this->dept->id, 'work_pattern_id' => $this->day->id]);
        $adminE = Employee::create(['no' => 'E9', 'name' => '管理 次郎', 'department_id' => $this->dept->id, 'work_pattern_id' => $this->day->id]);
        $this->dept->update(['manager_employee_id' => $this->boss->id]);
        $this->bossU = User::create(['name' => '責任 太郎', 'login_id' => 'E1', 'role' => 'chief', 'employee_id' => $this->boss->id, 'password' => 'password-123']);
        $this->staffU = User::create(['name' => '担当 花子', 'login_id' => 'E2', 'role' => 'staff', 'employee_id' => $this->staff->id, 'password' => 'password-123']);
        $this->admin = User::create(['name' => '管理 次郎', 'login_id' => 'E9', 'role' => 'admin', 'employee_id' => $adminE->id, 'password' => 'password-123']);
    }

    private function punch(Employee $e, string $at, string $type): Punch
    {
        return Punch::create(['employee_id' => $e->id, 'at' => $at, 'type' => $type]);
    }

    public function test_1日の計算は丸めず休憩と深夜と所定外を数える(): void
    {
        $this->punch($this->staff, '2026-12-21 08:50:30', 'in');
        $this->punch($this->staff, '2026-12-21 12:00:00', 'break_start');
        $this->punch($this->staff, '2026-12-21 13:00:00', 'break_end');
        $this->punch($this->staff, '2026-12-21 23:30:59', 'out');
        $d = Attendance::day($this->staff, '2026-12-21');
        $this->assertSame((23 * 60 + 30) - (8 * 60 + 50) - 60, $d['work']);   // 秒は切り捨て: 13:40 = 820分
        $this->assertSame(820 - 480, $d['overtime']);
        $this->assertSame(820 - 480, $d['over8']);
        $this->assertSame(90, $d['night']);
        $this->assertSame(0, $d['late']);
        $this->assertFalse($d['auto_break']);
    }

    public function test_休憩の打刻が無ければ勤務パターンの休憩を引く_遅刻も数える(): void
    {
        $this->punch($this->staff, '2026-12-21 09:12:00', 'in');
        $this->punch($this->staff, '2026-12-21 18:00:00', 'out');
        $d = Attendance::day($this->staff, '2026-12-21');
        $this->assertTrue($d['auto_break']);
        $this->assertSame(528 - 60, $d['work']);
        $this->assertSame(12, $d['late']);
        $this->assertSame(0, $d['overtime']);
    }

    public function test_夜勤は日をまたいでも1日にまとまる(): void
    {
        $night = WorkPattern::create(['name' => '夜勤', 'start_time' => '21:00', 'end_time' => '06:00', 'break_minutes' => 60, 'workdays' => '1,2,3,4,5', 'legal_holiday_dow' => 0]);
        $this->staff->update(['work_pattern_id' => $night->id]);
        $this->staff->refresh();
        $this->punch($this->staff, '2026-12-21 21:00:00', 'in');
        $this->punch($this->staff, '2026-12-22 01:00:00', 'break_start');
        $this->punch($this->staff, '2026-12-22 02:00:00', 'break_end');
        $this->punch($this->staff, '2026-12-22 04:30:00', 'out');
        $d = Attendance::day($this->staff, '2026-12-21');
        $this->assertSame(450 - 60, $d['work']);
        $this->assertSame(480, $this->staff->pattern()->scheduledMinutes());
        $this->assertSame(390 - 60, $d['night']);   // 22:00〜04:30 の 390分 − 休憩の 60分
        $this->assertSame([], Attendance::day($this->staff, '2026-12-22')['punches']->all());
    }

    public function test_区切りをまたぐ夜勤は勤務パターンの区切りで1日にまとまり_退勤も打てる(): void
    {
        // 21:00〜翌06:00 は 05:00 の区切りをまたぐ。区切りを 12:00 にした勤務パターンなら、06:10 の退勤もその日に入る
        $this->assertTrue(WorkPattern::boundaryInside('21:00', '06:00', '05:00'));
        $this->assertFalse(WorkPattern::boundaryInside('21:00', '06:00', '12:00'));
        $this->assertFalse(WorkPattern::boundaryInside('09:00', '18:00', '05:00'));
        $night = WorkPattern::create(['name' => '夜勤', 'start_time' => '21:00', 'end_time' => '06:00', 'break_minutes' => 60, 'workdays' => '1,2,3,4,5', 'legal_holiday_dow' => 0, 'day_start' => '12:00']);
        $this->staff->update(['work_pattern_id' => $night->id]);
        $this->staff->refresh();
        $this->punch($this->staff, '2026-12-21 20:55:00', 'in');
        $this->punch($this->staff, '2026-12-22 01:00:00', 'break_start');
        $this->punch($this->staff, '2026-12-22 02:00:00', 'break_end');
        $this->punch($this->staff, '2026-12-22 06:10:00', 'out');
        $d = Attendance::day($this->staff, '2026-12-21');
        $this->assertSame(['in', 'break_start', 'break_end', 'out'], $d['punches']->pluck('type')->all());
        $this->assertSame(555 - 60, $d['work']);   // 20:55〜06:10 の 555分 − 休憩 60分
        $this->assertSame(420 - 60, $d['night']);  // 22:00〜05:00 の 420分 − 休憩 60分
        $this->assertSame([], $d['issues']);
        $this->assertSame('2026-12-21', Attendance::workDate(Carbon::parse('2026-12-22 05:30:00'), $this->staff));
        $this->assertSame('2026-12-22 06:00:00', Attendance::at($this->staff, '2026-12-21', '06:00')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-21 21:00:00', Attendance::at($this->staff, '2026-12-21', '21:00')->format('Y-m-d H:i:s'));

        // 夜勤の退勤を打刻の修正で直すと、翌朝の時刻として入り、同じ日の勤務に入る
        $out = Punch::where('employee_id', $this->staff->id)->where('type', 'out')->first();
        $r = AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'punch_fix', 'date' => '2026-12-21', 'punch_type' => 'out', 'punch_time' => '06:20',
            'target_punch_id' => $out->id, 'reason' => '押し忘れて遅れて押した']);
        $this->assertSame([], $r->problems());
        $r->submit($this->staffU);
        $r->approve($this->bossU);
        $this->assertSame('2026-12-22 06:20:00', Punch::where('request_id', $r->id)->first()->at->format('Y-m-d H:i:s'));
        $this->assertSame('06:20', Attendance::day($this->staff, '2026-12-21')['last_out']);

        // 夜勤の途中（翌朝 05:30）でも勤務中のままで、退勤を押せる
        $this->boss->update(['work_pattern_id' => $night->id]);
        $this->boss->refresh();
        Carbon::setTestNow('2026-12-24 21:00:00');
        PunchService::punch($this->boss, 'in', $this->bossU);
        Carbon::setTestNow('2026-12-25 05:30:00');
        $this->assertSame('working', PunchService::state($this->boss));
        PunchService::punch($this->boss, 'out', $this->bossU);
        $this->assertSame('off', PunchService::state($this->boss));
        $this->assertSame(510 - 60, Attendance::day($this->boss, '2026-12-24')['work']);   // 8時間30分 − 自動で引く休憩 60分
    }

    public function test_法定休日の勤務は法定休日に入り_8時間超には入れない(): void
    {
        $this->punch($this->staff, '2026-12-20 09:00:00', 'in');
        $this->punch($this->staff, '2026-12-20 19:00:00', 'out');
        $d = Attendance::day($this->staff, '2026-12-20');   // 日曜
        $this->assertSame('legal_holiday', $d['kind']);
        $this->assertSame(540, $d['legal_holiday']);
        $this->assertSame(0, $d['over8']);
        $this->assertSame(540, $d['overtime']);
        Schedule::create(['employee_id' => $this->staff->id, 'date' => '2026-12-22', 'kind' => 'holiday']);
        $this->assertSame('holiday', Attendance::plan($this->staff, '2026-12-22')['kind']);
    }

    public function test_打刻漏れと出勤日の打刻なしを知らせる(): void
    {
        $this->punch($this->staff, '2026-12-21 09:00:00', 'in');
        $this->assertContains('退勤の打刻がありません', Attendance::day($this->staff, '2026-12-21')['issues']);
        $this->assertTrue(Attendance::day($this->staff, '2026-12-22')['absent']);
        $this->assertFalse(Attendance::day($this->staff, '2026-12-23')['absent']);   // 今日はまだ
    }

    public function test_打刻は状態どおりにしか押せず_書き換えも削除もできない(): void
    {
        Carbon::setTestNow('2026-12-23 08:55:00');
        $p = PunchService::punch($this->staff, 'in', $this->staffU);
        $this->assertSame('working', PunchService::state($this->staff));
        try {
            PunchService::punch($this->staff, 'in', $this->staffU);
            $this->fail();
        } catch (\DomainException $e) {
            $this->assertStringContainsString('押せません', $e->getMessage());
        }
        try {
            PunchService::punch($this->staff, 'out', $this->bossU);   // 他人の打刻はできない
            $this->fail();
        } catch (\DomainException $e) {
            $this->assertStringContainsString('本人だけ', $e->getMessage());
        }
        $this->expectException(\DomainException::class);
        $p->update(['at' => '2026-12-23 08:00:00']);
    }

    public function test_打刻は削除できない(): void
    {
        $p = $this->punch($this->staff, '2026-12-21 09:00:00', 'in');
        $this->expectException(\DomainException::class);
        $p->delete();
    }

    public function test_打刻の修正は承認で新しい打刻を足し_元の打刻に印を付ける(): void
    {
        $wrong = $this->punch($this->staff, '2026-12-21 09:00:00', 'in');
        $this->punch($this->staff, '2026-12-21 10:00:00', 'out');
        $r = AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'punch_fix', 'date' => '2026-12-21', 'punch_type' => 'out', 'punch_time' => '18:30',
            'target_punch_id' => $wrong->id + 1, 'reason' => '押し間違い']);
        $r->submit($this->staffU);
        $this->assertSame($this->bossU->id, $r->approver_user_id);
        $this->assertFalse($r->canApprove($this->staffU));
        $r->approve($this->bossU);
        $this->assertNotNull(Punch::find($wrong->id + 1)->voided_at);
        $this->assertSame(3, Punch::count());
        $d = Attendance::day($this->staff, '2026-12-21');
        $this->assertSame('18:30', $d['last_out']);
        $this->assertTrue($d['corrected']);
        $this->assertTrue(AuditLog::where('action', 'punch_fix')->exists());
    }

    public function test_自分の申請は管理者でも自分で承認できない(): void
    {
        $r = AttendanceRequest::create(['employee_id' => $this->admin->employee_id, 'type' => 'overtime', 'date' => '2026-12-21', 'start_time' => '18:00', 'end_time' => '19:00', 'reason' => 'x']);
        $r->submit($this->admin);
        $this->assertFalse($r->canApprove($this->admin));
        $this->assertTrue($r->canApprove($this->bossU));
        $this->expectException(\DomainException::class);
        $r->approve($this->admin);
    }

    public function test_差し戻しは理由が要り_直して申請し直せる(): void
    {
        $r = AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'overtime', 'date' => '2026-12-21', 'start_time' => '18:00', 'end_time' => '19:00', 'reason' => 'x']);
        $r->submit($this->staffU);
        try {
            $r->reject($this->bossU, ' ');
            $this->fail();
        } catch (\DomainException) {
        }
        $r->reject($this->bossU, '時間を確かめて');
        $this->assertTrue($r->canEdit($this->staffU));
        $r->submit($this->staffU);
        $this->assertSame('submitted', $r->status);
        $this->assertSame(3, $r->events()->count());   // 申請・差し戻し・申請し直し
    }

    public function test_締めた月は打刻も申請も承認もできず_解除は管理者が理由つき(): void
    {
        $r = AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'overtime', 'date' => '2026-11-20', 'start_time' => '18:00', 'end_time' => '19:00', 'reason' => 'x']);
        $r->submit($this->staffU);
        try {
            MonthClose::close('2026-11', $this->admin);   // 承認待ちが残っている
            $this->fail();
        } catch (\DomainException $e) {
            $this->assertStringContainsString('承認待ち', $e->getMessage());
        }
        $r->approve($this->bossU);
        try {
            MonthClose::close('2026-11', $this->bossU);
            $this->fail();
        } catch (\DomainException) {
        }
        MonthClose::close('2026-11', $this->admin);
        $r2 = AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'overtime', 'date' => '2026-11-21', 'start_time' => '18:00', 'end_time' => '19:00', 'reason' => 'x']);
        $this->assertNotEmpty(array_filter($r2->problems(), fn ($p) => str_contains($p, '締めてあります')));
        try {
            MonthClose::reopen('2026-11', $this->admin, '');
            $this->fail();
        } catch (\DomainException) {
        }
        MonthClose::reopen('2026-11', $this->admin, '修正のため');
        $this->assertFalse(MonthClose::isClosed('2026-11-21'));
        $this->assertSame(2, AuditLog::whereIn('action', ['close', 'reopen'])->count());
        Carbon::setTestNow('2026-12-23 09:00:00');
        MonthClose::close('2026-12', $this->admin);
        $this->expectException(\DomainException::class);
        PunchService::punch($this->staff, 'in', $this->staffU);
    }

    public function test_有給の残りは古い付与から引き_足りなければ申請できない(): void
    {
        LeaveGrant::create(['employee_id' => $this->staff->id, 'granted_on' => '2025-04-01', 'days' => 1, 'expires_on' => '2027-03-31']);
        LeaveGrant::create(['employee_id' => $this->staff->id, 'granted_on' => '2026-04-01', 'days' => 1, 'expires_on' => '2028-03-31']);
        $this->assertSame(2.0, LeaveBalance::remaining($this->staff, '2026-12-23'));
        $a = AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'leave', 'date' => '2026-12-24', 'leave_kind' => 'paid']);
        $a->submit($this->staffU);
        $a->approve($this->bossU);
        $b = AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'leave', 'date' => '2026-12-25', 'leave_kind' => 'paid_am']);
        $b->submit($this->staffU);
        $this->assertSame(0.5, LeaveBalance::remaining($this->staff, '2026-12-23'));
        $this->assertSame(1.0, LeaveBalance::summary($this->staff)['remaining']);   // 承認済みだけで数える
        $c = AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'leave', 'date' => '2026-12-28', 'leave_kind' => 'paid']);
        $this->assertNotEmpty(array_filter($c->problems(), fn ($p) => str_contains($p, '残りが足りません')));
        $this->assertSame(1.0, LeaveBalance::remaining($this->staff, '2027-04-01', null, false));   // 2025年の付与は期限切れ（使った1日はそこから引いた）
    }

    public function test_付与は直せない(): void
    {
        $g = LeaveGrant::create(['employee_id' => $this->staff->id, 'granted_on' => '2026-04-01', 'days' => 10, 'expires_on' => '2028-03-31']);
        $this->expectException(\DomainException::class);
        $g->update(['days' => 20]);
    }

    public function test_記録のある社員は削除できず_アカウントも削除できない(): void
    {
        $this->punch($this->staff, '2026-12-21 09:00:00', 'in');
        try {
            $this->staff->delete();
            $this->fail();
        } catch (\DomainException) {
        }
        $empty = Employee::create(['no' => 'E5', 'name' => '新人', 'department_id' => $this->dept->id]);
        $empty->delete();
        $this->assertNull(Employee::find($empty->id));
        $this->expectException(\DomainException::class);
        $this->staffU->delete();
    }

    public function test_担当は自分だけ_責任者は部署_管理者は全員が見える(): void
    {
        $other = Department::create(['code' => 'B', 'name' => '製造部']);
        $x = Employee::create(['no' => 'X1', 'name' => '他部署', 'department_id' => $other->id]);
        $this->assertSame([$this->staff->id], $this->staffU->visibleEmployeeIds());
        $this->assertNotContains($x->id, $this->bossU->visibleEmployeeIds());
        $this->assertContains($this->staff->id, $this->bossU->visibleEmployeeIds());
        $this->assertContains($x->id, $this->admin->visibleEmployeeIds());
    }

    public function test_退職した社員は入れない(): void
    {
        $this->staff->update(['status' => 'retired']);
        $this->assertFalse($this->staffU->fresh()->canAccessPanel(\Filament\Facades\Filament::getDefaultPanel()));
    }

    public function test_ログインの失敗が5回続くと止まる(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse(LoginGuard::blocked('E2', '10.0.0.1'));
            LoginGuard::fail('E2', '10.0.0.1');
        }
        $this->assertTrue(LoginGuard::blocked('E2', '10.0.0.2'));   // 同じIDなら接続元が違っても止まる
        $this->assertFalse(LoginGuard::blocked('E1', '10.0.0.3'));
        LoginGuard::clear('E2', '10.0.0.1');
        $this->assertFalse(LoginGuard::blocked('E2', '10.0.0.2'));
    }

    public function test_発行したパスワードは本人が変えると印が外れる(): void
    {
        $this->staffU->forceFill(['password' => 'issued-pass-1', 'must_change_password' => true])->save();
        $this->assertTrue($this->staffU->fresh()->must_change_password);
        $u = $this->staffU->fresh();
        $u->password = 'my-new-pass-2';
        $u->save();
        $this->assertFalse($u->fresh()->must_change_password);
    }

    /** 自前の鍵で ID Token を作り、組織の検証が効くか確かめる */
    private function token(array $claims, $key): string
    {
        $b = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $h = $b(json_encode(['alg' => 'RS256', 'kid' => 'k1'])).'.'.$b(json_encode($claims));
        openssl_sign($h, $sig, $key, OPENSSL_ALGO_SHA256);
        return $h.'.'.$b($sig);
    }

    public function test_GoogleとMicrosoftは自社の組織のアカウントだけ通す(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $d = openssl_pkey_get_details($key)['rsa'];
        $b = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $jwks = [['kid' => 'k1', 'n' => $b($d['n']), 'e' => $b($d['e'])]];
        config(['kattend.auth' => 'google', 'kattend.oidc.client_id' => 'cid', 'kattend.oidc.google_hd' => 'example.co.jp']);
        $c = ['issuers' => ['https://accounts.google.com'], 'jwks' => ''];
        $base = ['iss' => 'https://accounts.google.com', 'aud' => 'cid', 'exp' => time() + 600, 'nonce' => 'n1', 'email' => 'a@example.co.jp', 'email_verified' => true];
        $this->assertTrue(OidcController::verify($this->token($base + ['hd' => 'example.co.jp'], $key), 'n1', $c, $jwks)[0]);
        $this->assertFalse(OidcController::verify($this->token(array_merge($base, ['email' => 'a@gmail.com']), $key), 'n1', $c, $jwks)[0]);   // hd が無い個人のアカウント
        $this->assertFalse(OidcController::verify($this->token($base + ['hd' => 'other.co.jp'], $key), 'n1', $c, $jwks)[0]);
        $this->assertFalse(OidcController::verify($this->token($base + ['hd' => 'example.co.jp'], $key), 'n2', $c, $jwks)[0]);   // nonce 違い
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertFalse(OidcController::verify($this->token($base + ['hd' => 'example.co.jp'], $other), 'n1', $c, $jwks)[0]);   // 署名違い
        $t = '11111111-2222-3333-4444-555555555555';
        config(['kattend.auth' => 'microsoft', 'kattend.oidc.ms_tenant' => $t]);
        $c = ['issuers' => ["https://login.microsoftonline.com/$t/v2.0"], 'jwks' => ''];
        $ms = ['iss' => "https://login.microsoftonline.com/$t/v2.0", 'aud' => 'cid', 'exp' => time() + 600, 'nonce' => 'n1', 'email' => 'a@example.co.jp'];
        $this->assertTrue(OidcController::verify($this->token($ms + ['tid' => $t], $key), 'n1', $c, $jwks)[0]);
        $this->assertFalse(OidcController::verify($this->token($ms + ['tid' => '99999999-2222-3333-4444-555555555555'], $key), 'n1', $c, $jwks)[0]);
        config(['kattend.oidc.ms_tenant' => '']);
        $this->assertFalse(OidcController::verify($this->token($ms + ['tid' => $t], $key), 'n1', $c, $jwks)[0]);   // テナントIDが無ければだれも入れない
    }

    public function test_給与ソフト向けCSVはShift_JISで社員ごと1行(): void
    {
        $this->punch($this->staff, '2026-12-21 09:00:00', 'in');
        $this->punch($this->staff, '2026-12-21 19:00:00', 'out');
        $csv = mb_convert_encoding(PayrollCsv::build('2026-12', [$this->staff->id], 'month'), 'UTF-8', 'SJIS-win');
        $lines = preg_split('/\r\n/', trim($csv));
        $this->assertCount(2, $lines);
        $this->assertStringStartsWith('社員番号,氏名,部署', $lines[0]);
        $this->assertStringContainsString('E2,"担当 花子",営業部', $lines[1]);
        $daily = mb_convert_encoding(PayrollCsv::build('2026-12', [$this->staff->id], 'daily'), 'UTF-8', 'SJIS-win');
        $this->assertSame(32, count(preg_split('/\r\n/', trim($daily))));
    }

    public function test_MCPは読む_点検_下書きだけで_承認や締めの道具は無く記録に残る(): void
    {
        $names = array_column(\App\Mcp\Tools::definitions(), 'name');
        foreach ($names as $n) {
            $this->assertDoesNotMatchRegularExpression('/approve|reject|close|reopen|punch_in|csv/', $n);
        }
        $call = fn ($name, $args) => Server::handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]], 'test');
        $r = $call('attend_draft', ['employee' => 'E2', 'type' => 'leave', 'date' => '2026-12-28', 'leave_kind' => 'special', 'source' => '本人のメール']);
        $this->assertArrayNotHasKey('isError', $r['result']);
        $req = AttendanceRequest::latest('id')->first();
        $this->assertSame('draft', $req->status);
        $this->assertTrue($req->drafted_by_ai);
        $this->assertTrue($call('attend_approve', ['request' => $req->no])['result']['isError']);
        $this->assertSame(2, McpLog::count());
        $this->assertFalse(McpLog::latest('id')->first()->ok);
        $t = $call('attend_timesheet', ['employee' => 'E2', 'ym' => '2026-12']);
        $this->assertStringContainsString('"unit":"minutes"', $t['result']['content'][0]['text']);
    }

    private function leaveOn(string $date, string $kind, bool $approve = true): AttendanceRequest
    {
        $r = AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'leave', 'date' => $date, 'leave_kind' => $kind]);
        $r->submit($this->staffU);
        if ($approve) {
            $r->approve($this->bossU);
        }
        return $r;
    }

    public function test_月の最後の日の休暇も月の集計とCSVに入る(): void
    {
        LeaveGrant::create(['employee_id' => $this->staff->id, 'granted_on' => '2026-04-01', 'days' => 10, 'expires_on' => '2028-03-31']);
        $this->leaveOn('2026-12-31', 'paid');
        $this->leaveOn('2026-11-30', 'paid');
        Carbon::setTestNow('2027-01-10 12:00:00');
        foreach (['2026-11' => 29, '2026-12' => 30] as $ym => $i) {
            $m = Attendance::month($this->staff, $ym);
            $this->assertSame(1.0, $m['sum']['paid_days'], $ym);
            $this->assertSame([], $m['days'][$i]['issues'], $ym);
        }
    }

    public function test_月の最後の日の承認待ちが残っていれば締められない(): void
    {
        $this->leaveOn('2026-10-31', 'special', false);
        $this->expectException(\DomainException::class);
        MonthClose::close('2026-10', $this->admin);
    }

    public function test_承認した欠勤は欠勤日数に入る(): void
    {
        $this->leaveOn('2026-12-21', 'absence');
        $m = Attendance::month($this->staff, '2026-12');
        $this->assertSame([], $m['days'][20]['issues']);
        $before = collect($m['days'])->where('absent', true)->count();
        $this->assertSame($before + 1, $m['sum']['absent_days']);
    }

    public function test_早朝の勤務も5時までは深夜に数える(): void
    {
        $p = WorkPattern::create(['name' => '早朝', 'start_time' => '03:00', 'end_time' => '12:00', 'break_minutes' => 60, 'workdays' => '1,2,3,4,5', 'legal_holiday_dow' => 0, 'day_start' => '01:00']);
        $this->staff->update(['work_pattern_id' => $p->id]);
        $this->staff->refresh();
        foreach ([['03:00', 'in'], ['07:00', 'break_start'], ['08:00', 'break_end'], ['12:00', 'out']] as [$t, $ty]) {
            $this->punch($this->staff, "2026-12-21 $t:00", $ty);
        }
        $this->assertSame(120, Attendance::day($this->staff, '2026-12-21')['night']);
    }

    public function test_同じ日に二重の有給と休日の有給は申請できない(): void
    {
        LeaveGrant::create(['employee_id' => $this->staff->id, 'granted_on' => '2026-04-01', 'days' => 10, 'expires_on' => '2028-03-31']);
        $this->leaveOn('2026-12-24', 'paid');
        $new = fn ($d, $k) => AttendanceRequest::create(['employee_id' => $this->staff->id, 'type' => 'leave', 'date' => $d, 'leave_kind' => $k]);
        $this->assertStringContainsString('同じ日に', implode('', $new('2026-12-24', 'paid')->problems()));
        $this->assertStringContainsString('休日です', implode('', $new('2026-12-27', 'paid')->problems()));
        $this->leaveOn('2026-12-25', 'paid_am');
        $this->assertSame([], $new('2026-12-25', 'paid_pm')->problems());   // 午前と午後は重ならない
        $this->assertNotEmpty($new('2026-12-25', 'paid_am')->problems());
    }

    public function test_付与した当日から有効な付与に数える(): void
    {
        LeaveGrant::create(['employee_id' => $this->staff->id, 'granted_on' => '2026-12-23', 'days' => 10, 'expires_on' => '2028-12-22']);
        $this->assertSame(10.0, LeaveBalance::summary($this->staff)['granted_valid']);
    }
}
