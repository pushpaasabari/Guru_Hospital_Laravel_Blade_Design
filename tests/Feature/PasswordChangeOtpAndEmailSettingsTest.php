<?php

namespace Tests\Feature;

use App\Mail\PasswordChangeOtpMail;
use App\Models\AuditLog;
use App\Models\EmailSecuritySetting;
use App\Models\PasswordChangeOtp;
use App\Models\User;
use App\Services\EmailOtpService;
use App\Support\SecurityInputSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordChangeOtpAndEmailSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $standardAdmin;
    protected User $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Hospital Super Admin',
            'email' => 'admin@guruhospital.local',
            'password' => bcrypt('Admin@Guru2026'),
            'role' => 'super_admin',
            'is_active' => true,
            'password_change_enabled' => true,
        ]);

        $this->standardAdmin = User::create([
            'name' => 'Standard Administrator',
            'email' => 'subadmin@guruhospital.local',
            'password' => bcrypt('SubAdmin@2026'),
            'role' => 'administrator',
            'is_active' => true,
            'password_change_enabled' => true,
        ]);

        $this->doctor = User::create([
            'name' => 'Dr. Ambika MS',
            'email' => 'ambika@guruhospital.local',
            'password' => bcrypt('Doctor@Guru2026'),
            'role' => 'doctor',
            'is_active' => true,
            'password_change_enabled' => false,
        ]);
    }

    public function test_non_admin_cannot_access_email_security_or_toggle_password_permissions(): void
    {
        // Only Super Admin may access SMTP Email Credentials & Security Settings
        foreach ([$this->standardAdmin, $this->doctor] as $nonSuperAdmin) {
            $this->actingAs($nonSuperAdmin)->get(route('admin.email-security.index'))->assertStatus(403);
            $this->actingAs($nonSuperAdmin)->put(route('admin.email-security.update'), [])->assertStatus(403);
            $this->actingAs($nonSuperAdmin)->post(route('admin.email-security.test'), [])->assertStatus(403);
            $this->actingAs($nonSuperAdmin)->post(route('admin.email-security.activate-all'))->assertStatus(403);
        }

        // Standard Administrator cannot modify Super Admin permissions, and clinical staff cannot toggle permissions
        $this->actingAs($this->standardAdmin)
            ->patch(route('users.toggle-password-permission', $this->admin))
            ->assertStatus(403);

        $this->actingAs($this->doctor)
            ->patch(route('users.toggle-password-permission', $this->doctor))
            ->assertStatus(403);
    }

    public function test_admin_email_credentials_are_sanitized_validated_and_stored_encrypted(): void
    {
        $response = $this->actingAs($this->admin)->put(route('admin.email-security.update'), [
            'mailer' => 'SMTP',
            'smtp_host' => "  https://<b>SMTP.GMAIL.COM</b>/mail \r\n ",
            'smtp_port' => '587',
            'smtp_encryption' => 'TLS',
            'smtp_username' => "  <script>alert(1)</script>otp@guruhospital.com\n ",
            'smtp_password' => "AppPass#2026!\r\n",
            'clear_smtp_password' => false,
            'from_address' => " <b>OTP@GuruHospital.COM</b>\r\n ",
            'from_name' => "  <b>Guru</b> Hospital  \n ",
            'reply_to_address' => "  support@guruhospital.com \r\n ",
            'allow_password_change' => true,
            'otp_expiry_minutes' => 15,
            'otp_max_attempts' => 4,
        ]);

        $response->assertRedirect(route('admin.email-security.index'));

        $setting = EmailSecuritySetting::current()->fresh();
        $this->assertSame('smtp.gmail.com', $setting->smtp_host);
        $this->assertSame(587, $setting->smtp_port);
        $this->assertSame('tls', $setting->smtp_encryption);
        $this->assertSame('alert(1)otp@guruhospital.com', $setting->smtp_username);
        $this->assertSame('otp@guruhospital.com', $setting->from_address);
        $this->assertSame('Guru Hospital', $setting->from_name);
        $this->assertSame('support@guruhospital.com', $setting->reply_to_address);
        $this->assertTrue($setting->allow_password_change);
        $this->assertSame(15, $setting->otp_expiry_minutes);
        $this->assertSame(4, $setting->otp_max_attempts);

        // Secret must be encrypted in DB and stripped of header-injection newlines
        $this->assertNotSame('AppPass#2026!', $setting->smtp_password_encrypted);
        $this->assertSame('AppPass#2026!', $setting->getSmtpPassword());

        // Blank password keeps saved encrypted password intact & Inertia prop never exposes secret
        $this->actingAs($this->admin)->put(route('admin.email-security.update'), [
            'mailer' => 'smtp',
            'smtp_host' => 'smtp.gmail.com',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'smtp_username' => 'otp@guruhospital.com',
            'smtp_password' => '',
            'clear_smtp_password' => false,
            'from_address' => 'otp@guruhospital.com',
            'from_name' => 'Guru Hospital',
            'allow_password_change' => true,
            'otp_expiry_minutes' => 10,
            'otp_max_attempts' => 5,
        ])->assertRedirect(route('admin.email-security.index'));

        $this->assertSame('AppPass#2026!', EmailSecuritySetting::current()->getSmtpPassword());

        $this->actingAs($this->admin)
            ->get(route('admin.email-security.index'))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/EmailSecurity')
                ->where('settings.has_smtp_password', true)
                ->missing('settings.smtp_password_encrypted')
                ->missing('settings.smtp_password')
            );

        // Invalid inputs are rejected cleanly
        $this->actingAs($this->admin)->put(route('admin.email-security.update'), [
            'mailer' => 'smtp',
            'smtp_host' => 'invalid host with spaces!',
            'smtp_port' => 99999,
            'smtp_encryption' => 'invalid',
            'from_address' => 'not-an-email',
            'from_name' => 'Guru Hospital',
            'allow_password_change' => true,
            'otp_expiry_minutes' => 2,
            'otp_max_attempts' => 20,
        ])->assertSessionHasErrors([
            'smtp_host',
            'smtp_port',
            'smtp_encryption',
            'from_address',
            'otp_expiry_minutes',
            'otp_max_attempts',
        ]);
    }

    public function test_admin_can_send_smtp_test_email_and_permission_is_required_before_staff_password_change(): void
    {
        Mail::fake();

        $this->configureValidEmailSettings(allowPasswordChange: true);

        // Admin sends live test email
        $this->actingAs($this->admin)->post(route('admin.email-security.test'), [
            'test_recipient_email' => "  TEST@GuruHospital.LOCAL\r\n ",
        ])->assertRedirect(route('admin.email-security.index'));

        Mail::assertSent(PasswordChangeOtpMail::class, function (PasswordChangeOtpMail $mail) {
            return $mail->isTestEmail === true && $mail->hasTo('test@guruhospital.local');
        });

        // Doctor has NOT been granted admin password-change permission yet
        $this->actingAs($this->doctor)
            ->post(route('password.settings.send-otp'))
            ->assertRedirect(route('password.settings'))
            ->assertSessionHas('error');

        Mail::assertNotSent(PasswordChangeOtpMail::class, fn ($m) => !$m->isTestEmail);

        // Admin activates permission for Doctor
        $this->actingAs($this->admin)
            ->patch(route('users.toggle-password-permission', $this->doctor))
            ->assertSessionHas('status');

        $this->assertTrue($this->doctor->fresh()->password_change_enabled);

        // Admin also test global disable blocks even permitted staff
        $setting = EmailSecuritySetting::current();
        $setting->allow_password_change = false;
        $setting->save();

        $this->actingAs($this->doctor)
            ->post(route('password.settings.send-otp'))
            ->assertSessionHas('error');

        $this->actingAs($this->doctor)
            ->post(route('password.settings.update'), [
                'current_password' => 'Doctor@Guru2026',
                'otp' => '123456',
                'new_password' => 'NewDoctor@2026',
                'new_password_confirmation' => 'NewDoctor@2026',
            ])
            ->assertSessionHas('error');

        $this->assertTrue(Hash::check('Doctor@Guru2026', $this->doctor->fresh()->password));
    }

    public function test_user_can_change_password_using_email_otp_and_respects_attempts_and_replay(): void
    {
        Mail::fake();

        $this->configureValidEmailSettings(allowPasswordChange: true);
        $this->doctor->password_change_enabled = true;
        $this->doctor->save();

        $capturedOtp = null;
        $this->actingAs($this->doctor)
            ->post(route('password.settings.send-otp'))
            ->assertRedirect(route('password.settings'))
            ->assertSessionHas('status');

        Mail::assertSent(PasswordChangeOtpMail::class, function (PasswordChangeOtpMail $mail) use (&$capturedOtp) {
            if (!$mail->isTestEmail && $mail->hasTo('ambika@guruhospital.local')) {
                $capturedOtp = $mail->otpCode;
                return true;
            }
            return false;
        });

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $capturedOtp);

        // Stored OTP is hashed, never plaintext
        $otpRow = PasswordChangeOtp::where('user_id', $this->doctor->id)->latest('id')->firstOrFail();
        $this->assertNotSame($capturedOtp, $otpRow->otp_hash);
        $this->assertTrue(Hash::check($capturedOtp, $otpRow->otp_hash));

        // Cooldown prevents immediate second OTP request
        $this->actingAs($this->doctor)
            ->post(route('password.settings.send-otp'))
            ->assertSessionHas('error');

        // Wrong OTP fails and increments attempts without changing password
        $this->actingAs($this->doctor)
            ->post(route('password.settings.update'), [
                'current_password' => 'Doctor@Guru2026',
                'otp' => '000000',
                'new_password' => 'NewDoctor@2026',
                'new_password_confirmation' => 'NewDoctor@2026',
            ])
            ->assertSessionHasErrors(['otp']);

        $this->assertSame(1, $otpRow->fresh()->attempts);
        $this->assertTrue(Hash::check('Doctor@Guru2026', $this->doctor->fresh()->password));

        // Valid current password + sanitized OTP (spaces stripped) updates password and rotates session version
        $oldRememberToken = $this->doctor->remember_token;
        $this->actingAs($this->doctor)
            ->withSession(['auth_session_version' => 1])
            ->post(route('password.settings.update'), [
                'current_password' => 'Doctor@Guru2026',
                'otp' => " {$capturedOtp} ",
                'new_password' => 'NewDoctor@2026',
                'new_password_confirmation' => 'NewDoctor@2026',
                'logout_other_sessions' => true,
            ])
            ->assertRedirect(route('password.settings'))
            ->assertSessionHas('status');

        $freshDoctor = $this->doctor->fresh();
        $this->assertTrue(Hash::check('NewDoctor@2026', $freshDoctor->password));
        $this->assertNotNull($freshDoctor->password_changed_at);
        $this->assertSame(2, $freshDoctor->session_version);
        $this->assertNotSame($oldRememberToken, $freshDoctor->remember_token);
        $this->assertNotNull($otpRow->fresh()->consumed_at);

        // Replaying the same OTP is rejected
        $this->actingAs($freshDoctor)
            ->withSession(['auth_session_version' => 2])
            ->post(route('password.settings.update'), [
                'current_password' => 'NewDoctor@2026',
                'otp' => $capturedOtp,
                'new_password' => 'AnotherDoctor@2026',
                'new_password_confirmation' => 'AnotherDoctor@2026',
            ])
            ->assertSessionHasErrors(['otp']);
    }

    public function test_logout_other_sessions_link_invalidates_stale_sessions_and_keeps_current_session(): void
    {
        // Trigger logout-all-other-sessions from an active session
        $response = $this->actingAs($this->doctor)
            ->withSession(['auth_session_version' => 1])
            ->post(route('password.settings.logout-other-sessions'));

        $response->assertRedirect(route('password.settings'));
        $response->assertSessionHas('status');

        $freshDoctor = $this->doctor->fresh();
        $this->assertSame(2, $freshDoctor->session_version);

        // Current session carrying updated auth_session_version = 2 remains authenticated
        $this->actingAs($freshDoctor)
            ->withSession(['auth_session_version' => 2])
            ->get(route('dashboard'))
            ->assertStatus(200);

        // Stale other-browser session carrying auth_session_version = 1 is forcefully logged out
        $staleResponse = $this->actingAs($freshDoctor)
            ->withSession(['auth_session_version' => 1])
            ->get(route('dashboard'));

        $staleResponse->assertRedirect(route('login'));
        $this->assertGuest();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.other_sessions_logged_out',
            'auditable_id' => $this->doctor->id,
        ]);
    }

    public function test_user_creation_and_input_sanitizer_clean_inputs_before_storing(): void
    {
        $this->assertSame('smtp.host.org', SecurityInputSanitizer::sanitizeHost(" HTTPS://<b>SMTP.HOST.ORG</b>/test\r\n"));
        $this->assertSame('123456', SecurityInputSanitizer::sanitizeOtp(' 12-34 56!abc '));

        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => "  <b>Dr. Kavitha</b>\r\n  ",
            'email' => "  KAVITHA@GuruHospital.Local\n ",
            'password' => 'NursePass@2026',
            'role' => 'doctor',
            'doctor_reg_no' => " <i>TNMC-99100</i> ",
            'department' => " OBG &amp; Gyn ",
            'password_change_enabled' => true,
        ])->assertRedirect(route('users.index'));

        $created = User::where('email', 'kavitha@guruhospital.local')->firstOrFail();
        $this->assertSame('Dr. Kavitha', $created->name);
        $this->assertSame('TNMC-99100', $created->doctor_reg_no);
        $this->assertTrue($created->password_change_enabled);
    }

    public function test_admin_can_update_own_email_in_settings_and_subsequent_otp_targets_new_email(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->configureValidEmailSettings(true);

        $admin = $this->createStaffUser([
            'role' => 'administrator',
            'email' => 'oldadmin@guruhospital.local',
            'password' => \Illuminate\Support\Facades\Hash::make('AdminPass@123'),
            'password_change_enabled' => true,
        ]);

        $this->actingAs($admin)
            ->post('/settings/password/send-otp')
            ->assertRedirect();

        $oldOtp = \App\Models\PasswordChangeOtp::where('user_id', $admin->id)
            ->where('email', 'oldadmin@guruhospital.local')
            ->first();

        $this->assertNotNull($oldOtp);
        $this->assertNull($oldOtp->consumed_at);

        $this->actingAs($admin)
            ->put('/settings/password/email', [
                'email' => "  <b>New.Admin@GuruHospital.COM</b>\x00  ",
                'current_password' => 'AdminPass@123',
            ])
            ->assertRedirect(route('password.settings'))
            ->assertSessionHasNoErrors();

        $admin->refresh();
        $this->assertSame('new.admin@guruhospital.com', $admin->email);

        $oldOtp->refresh();
        $this->assertNotNull($oldOtp->consumed_at);

        $this->actingAs($admin)
            ->post('/settings/password/send-otp')
            ->assertRedirect();

        $newOtp = \App\Models\PasswordChangeOtp::where('user_id', $admin->id)
            ->where('email', 'new.admin@guruhospital.com')
            ->whereNull('consumed_at')
            ->first();

        $this->assertNotNull($newOtp);
        \Illuminate\Support\Facades\Mail::assertSentCount(2);
        \Illuminate\Support\Facades\Mail::assertSent(
            \App\Mail\PasswordChangeOtpMail::class,
            fn ($mail) => $mail->hasTo('new.admin@guruhospital.com')
        );
    }

    public function test_admin_email_update_in_settings_validates_current_password_and_uniqueness(): void
    {
        $admin = $this->createStaffUser([
            'role' => 'administrator',
            'email' => 'custom-admin@guruhospital.local',
            'password' => \Illuminate\Support\Facades\Hash::make('AdminPass@123'),
        ]);

        $this->createStaffUser([
            'role' => 'doctor',
            'email' => 'taken@guruhospital.local',
        ]);

        $this->actingAs($admin)
            ->from('/settings/password')
            ->put('/settings/password/email', [
                'email' => 'updatedadmin@guruhospital.local',
                'current_password' => 'WrongPassword!',
            ])
            ->assertSessionHasErrors('email_current_password');

        $this->assertSame('custom-admin@guruhospital.local', $admin->fresh()->email);

        $this->actingAs($admin)
            ->from('/settings/password')
            ->put('/settings/password/email', [
                'email' => '  TAKEN@GuruHospital.LOCAL ',
                'current_password' => 'AdminPass@123',
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame('custom-admin@guruhospital.local', $admin->fresh()->email);
    }

    public function test_non_admin_cannot_update_email_via_password_settings_or_users_endpoint(): void
    {
        $admin = $this->createStaffUser([
            'role' => 'administrator',
            'email' => 'target-admin@guruhospital.local',
        ]);

        $doctor = $this->createStaffUser([
            'role' => 'doctor',
            'email' => 'doctor-check@guruhospital.local',
            'password' => \Illuminate\Support\Facades\Hash::make('DoctorPass@123'),
        ]);

        $this->actingAs($doctor)
            ->put('/settings/password/email', [
                'email' => 'hijack@guruhospital.local',
                'current_password' => 'DoctorPass@123',
            ])
            ->assertForbidden();

        $this->actingAs($doctor)
            ->put("/users/{$admin->id}", [
                'name' => 'Hijacked Admin',
                'email' => 'hijack@guruhospital.local',
                'role' => 'administrator',
            ])
            ->assertForbidden();

        $this->assertSame('target-admin@guruhospital.local', $admin->fresh()->email);
    }

    public function test_admin_can_update_admin_and_staff_emails_via_users_management_with_sanitization_and_self_demotion_guard(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->configureValidEmailSettings(true);

        $admin = $this->createStaffUser([
            'name' => 'Initial Admin',
            'role' => 'administrator',
            'email' => 'admin-before@guruhospital.local',
            'password_change_enabled' => true,
        ]);

        $doctor = $this->createStaffUser([
            'name' => 'Dr. Kumar',
            'role' => 'doctor',
            'email' => 'kumar@guruhospital.local',
        ]);

        $this->actingAs($admin)
            ->post('/settings/password/send-otp')
            ->assertRedirect();

        $pendingOtp = \App\Models\PasswordChangeOtp::where('user_id', $admin->id)->first();
        $this->assertNotNull($pendingOtp);
        $this->assertNull($pendingOtp->consumed_at);

        $this->actingAs($admin)
            ->from('/users')
            ->put("/users/{$admin->id}", [
                'name' => '  <b>Chief Administrator</b>  ',
                'email' => '  Admin.Updated@GuruHospital.COM  ',
                'role' => 'administrator',
                'doctor_reg_no' => '',
                'department' => '  <script>alert(1)</script>Administration  ',
                'password_change_enabled' => true,
            ])
            ->assertRedirect('/users')
            ->assertSessionHasNoErrors();

        $admin->refresh();
        $this->assertSame('Chief Administrator', $admin->name);
        $this->assertSame('admin.updated@guruhospital.com', $admin->email);
        $this->assertSame('alert(1)Administration', $admin->department);
        $this->assertNotNull($pendingOtp->fresh()->consumed_at);

        $this->actingAs($admin)
            ->from('/users')
            ->put("/users/{$admin->id}", [
                'name' => 'Chief Administrator',
                'email' => 'admin.updated@guruhospital.com',
                'role' => 'doctor',
            ])
            ->assertSessionHasErrors('role');

        $this->assertSame('administrator', $admin->fresh()->role);

        $this->actingAs($admin)
            ->from('/users')
            ->put("/users/{$doctor->id}", [
                'name' => '  Dr. Kumar MS  ',
                'email' => '  DR.KUMAR.NEW@GuruHospital.LOCAL  ',
                'role' => 'doctor',
                'doctor_reg_no' => 'TNMC-11223',
                'department' => 'General Surgery',
                'password_change_enabled' => false,
            ])
            ->assertRedirect('/users')
            ->assertSessionHasNoErrors();

        $doctor->refresh();
        $this->assertSame('Dr. Kumar MS', $doctor->name);
        $this->assertSame('dr.kumar.new@guruhospital.local', $doctor->email);
        $this->assertSame('TNMC-11223', $doctor->doctor_reg_no);
    }

    public function test_inertia_requests_handle_rate_limiting_with_flash_error_and_allow_multiple_otp_checks(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->configureValidEmailSettings(true);

        $admin = $this->createStaffUser([
            'role' => 'administrator',
            'email' => 'ratelimit-admin@guruhospital.local',
            'password_change_enabled' => true,
        ]);

        // Previously throttled at 5 attempts; per-user limiter now allows multiple checks without 429 modal
        for ($i = 0; $i < 6; $i++) {
            $response = $this->actingAs($admin)
                ->from('/settings/password')
                ->post('/settings/password/send-otp', [], ['X-Inertia' => 'true']);

            $response->assertRedirect('/settings/password');
        }

        // Trigger the 25-request email-otp-send limiter on the 26th request
        for ($i = 6; $i < 25; $i++) {
            $this->actingAs($admin)
                ->from('/settings/password')
                ->post('/settings/password/send-otp', [], ['X-Inertia' => 'true'])
                ->assertRedirect('/settings/password');
        }

        $throttled = $this->actingAs($admin)
            ->from('/settings/password')
            ->post('/settings/password/send-otp', [], ['X-Inertia' => 'true']);

        $throttled->assertStatus(303);
        $throttled->assertRedirect('/settings/password');
        $throttled->assertSessionHas('error');
        $this->assertStringContainsString('Too many attempts.', (string) session('error'));
    }

    private function createStaffUser(array $attributes = []): \App\Models\User
    {
        return \App\Models\User::create(array_merge([
            'name' => 'Staff Member',
            'email' => 'staff.' . uniqid() . '@guruhospital.local',
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass@123'),
            'role' => 'doctor',
            'is_active' => true,
            'password_change_enabled' => false,
        ], $attributes));
    }

    private function configureValidEmailSettings(bool $allowPasswordChange): EmailSecuritySetting
    {
        $setting = EmailSecuritySetting::current();
        $setting->mailer = 'smtp';
        $setting->smtp_host = 'smtp.gmail.com';
        $setting->smtp_port = 587;
        $setting->smtp_encryption = 'tls';
        $setting->smtp_username = 'otp@guruhospital.local';
        $setting->setSmtpPassword('SecretSmtpPass!');
        $setting->from_address = 'otp@guruhospital.local';
        $setting->from_name = 'Guru Hospital';
        $setting->allow_password_change = $allowPasswordChange;
        $setting->otp_expiry_minutes = 10;
        $setting->otp_max_attempts = 5;
        $setting->save();

        return $setting;
    }

    public function test_forgot_password_email_otp_resets_password_rotates_sessions_and_enforces_security_guards(): void
    {
        Mail::fake();

        // Missing SMTP config is cleanly reported on /login and POST /forgot-password/send-otp
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('smtpReady', false)
            );

        $this->from(route('login'))
            ->post(route('password.forgot.send-otp'), ['email' => $this->doctor->email])
            ->assertSessionHasErrors('forgot_email');

        // Configure valid SMTP (even with allow_password_change=false, forgot password uses hospital SMTP)
        $this->configureValidEmailSettings(allowPasswordChange: false);

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('smtpReady', true)
            );

        // Unknown email and deactivated account are blocked
        $this->from(route('login'))
            ->post(route('password.forgot.send-otp'), ['email' => 'missing@guruhospital.local'])
            ->assertSessionHasErrors('forgot_email');

        $inactive = $this->createStaffUser([
            'email' => 'inactive@guruhospital.local',
            'is_active' => false,
        ]);
        $this->from(route('login'))
            ->post(route('password.forgot.send-otp'), ['email' => $inactive->email])
            ->assertSessionHasErrors('forgot_email');
        Mail::assertNothingSent();

        // Valid active user requests Forgot Password Email OTP
        $capturedOtp = null;
        $this->from(route('login'))
            ->post(route('password.forgot.send-otp'), ['email' => "  AMBIKA@GuruHospital.LOCAL\r\n  "])
            ->assertSessionHas('forgot_otp_sent', true)
            ->assertSessionHas('forgot_email', 'ambika@guruhospital.local')
            ->assertSessionHas('status');

        Mail::assertSent(PasswordChangeOtpMail::class, function (PasswordChangeOtpMail $mail) use (&$capturedOtp) {
            if ($mail->isForgotPassword === true && $mail->hasTo('ambika@guruhospital.local')) {
                $capturedOtp = $mail->otpCode;
                return true;
            }
            return false;
        });

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $capturedOtp);

        // Cooldown prevents immediate second Forgot Password OTP request
        $this->from(route('login'))
            ->post(route('password.forgot.send-otp'), ['email' => 'ambika@guruhospital.local'])
            ->assertSessionHasErrors('forgot_email');

        // Wrong OTP fails & increments attempt counter without changing password
        $otpRow = PasswordChangeOtp::where('user_id', $this->doctor->id)->latest('id')->firstOrFail();
        $this->from(route('login'))
            ->post(route('password.forgot.reset'), [
                'email' => 'ambika@guruhospital.local',
                'otp' => '999999',
                'new_password' => 'ResetDoctor@2026',
                'new_password_confirmation' => 'ResetDoctor@2026',
            ])
            ->assertSessionHasErrors('forgot_otp');

        $this->assertSame(1, $otpRow->fresh()->attempts);
        $this->assertTrue(Hash::check('Doctor@Guru2026', $this->doctor->fresh()->password));

        // Valid OTP resets password, consumes OTP, and rotates session version
        $oldRememberToken = $this->doctor->remember_token;
        $this->post(route('password.forgot.reset'), [
            'email' => 'ambika@guruhospital.local',
            'otp' => " {$capturedOtp} ",
            'new_password' => 'ResetDoctor@2026',
            'new_password_confirmation' => 'ResetDoctor@2026',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $freshDoctor = $this->doctor->fresh();
        $this->assertTrue(Hash::check('ResetDoctor@2026', $freshDoctor->password));
        $this->assertNotNull($freshDoctor->password_changed_at);
        $this->assertSame(2, $freshDoctor->session_version);
        $this->assertNotSame($oldRememberToken, $freshDoctor->remember_token);
        $this->assertNotNull($otpRow->fresh()->consumed_at);

        // Replay is rejected & user can sign in with new password
        $this->post(route('password.forgot.reset'), [
            'email' => 'ambika@guruhospital.local',
            'otp' => $capturedOtp,
            'new_password' => 'AnotherPass@2026',
            'new_password_confirmation' => 'AnotherPass@2026',
        ])->assertSessionHasErrors('forgot_otp');

        $this->post('/login', [
            'email' => 'ambika@guruhospital.local',
            'password' => 'ResetDoctor@2026',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($freshDoctor);
    }
}
