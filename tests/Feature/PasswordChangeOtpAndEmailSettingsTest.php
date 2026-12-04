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
    protected User $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Hospital Administrator',
            'email' => 'admin@guruhospital.local',
            'password' => bcrypt('Admin@Guru2026'),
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
        $this->actingAs($this->doctor)->get(route('admin.email-security.index'))->assertStatus(403);
        $this->actingAs($this->doctor)->put(route('admin.email-security.update'), [])->assertStatus(403);
        $this->actingAs($this->doctor)->post(route('admin.email-security.test'), [])->assertStatus(403);
        $this->actingAs($this->doctor)->post(route('admin.email-security.activate-all'))->assertStatus(403);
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
}
