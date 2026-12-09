<?php

namespace Tests\Feature;

use App\Models\EmailVerificationOtp;
use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Services\EmailOtpService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailOtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_generated_code_verifies_the_user(): void
    {
        $user = User::factory()->unverified()->create();
        $service = app(EmailOtpService::class);

        $code = $service->generate($user);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        // Stored hashed, never in plain text.
        $otp = EmailVerificationOtp::where('user_id', $user->id)->first();
        $this->assertNotSame($code, $otp->code_hash);
        $this->assertSame(hash_hmac('sha256', $user->id.':'.$user->email.':'.$code, (string) config('app.key')), $otp->code_hash);

        $result = $service->verify($user, $code);
        $this->assertTrue($result['success']);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_wrong_codes_count_attempts_and_lock_after_five(): void
    {
        $user = User::factory()->unverified()->create();
        $service = app(EmailOtpService::class);
        $code = $service->generate($user);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 1; $i <= 4; $i++) {
            $this->assertFalse($service->verify($user, $wrong)['success']);
            $this->assertNull($user->fresh()->email_verified_at);
        }
        $locked = $service->verify($user, $wrong);
        $this->assertFalse($locked['success']);
        $this->assertStringContainsString('Too many', $locked['message']);

        // Even the correct code no longer works once locked.
        $this->assertFalse($service->verify($user, $code)['success']);
    }

    public function test_expired_code_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $service = app(EmailOtpService::class);
        $code = $service->generate($user);
        EmailVerificationOtp::where('user_id', $user->id)
            ->update(['expires_at' => now()->subMinute()]);

        $this->assertFalse($service->verify($user, $code)['success']);
    }

    public function test_new_code_invalidates_previous_and_respects_cooldown(): void
    {
        $user = User::factory()->unverified()->create();
        $service = app(EmailOtpService::class);
        $first = $service->generate($user);

        try {
            $service->generate($user);
            $this->fail('Expected cooldown exception.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        EmailVerificationOtp::where('user_id', $user->id)
            ->update(['created_at' => now()->subSeconds(61)]);
        $second = $service->generate($user);

        $this->assertFalse($service->verify($user, $first)['success']);
        $this->assertTrue($service->verify($user, $second)['success']);
    }

    public function test_user_sends_otp_notification_and_can_verify_via_http(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $user->sendEmailVerificationNotification();
        Notification::assertSentTo($user, VerifyEmail::class);
        $code = EmailVerificationOtp::where('user_id', $user->id)->latest()->first();
        $this->assertNotNull($code);

        // Recover the plain code by generating a fresh one through the service
        // is impossible (hashed), so verify via the HTTP endpoint using a code
        // generated explicitly here instead.
        $otp = app(EmailOtpService::class);
        EmailVerificationOtp::where('user_id', $user->id)->update(['created_at' => now()->subSeconds(61)]);
        $plain = $otp->generate($user);

        $this->actingAs($user)->post('/email/verify-otp', ['code' => $plain])
            ->assertRedirect('/dashboard');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }
}
