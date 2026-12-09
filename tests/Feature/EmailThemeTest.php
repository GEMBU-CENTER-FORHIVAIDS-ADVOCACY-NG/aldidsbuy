<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class EmailThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_email_uses_project_branded_template(): void
    {
        Notification::fake();
        $user = User::factory()->create(['name' => 'Adaeze']);

        $user->sendEmailVerificationNotification();

        Notification::assertSentTo($user, VerifyEmail::class);

        $html = view('emails.verify-email', [
            'code' => '012345',
            'userName' => 'Adaeze',
        ])->render();

        // Theme signatures: brass accent, paper background, sharp corners, wordmark.
        $this->assertStringContainsString('#a8872a', $html);
        $this->assertStringContainsString('#edeae4', $html);
        $this->assertStringContainsString('ALDIDSBUY', $html);
        $this->assertStringContainsString('Verify your email address', $html);
        $this->assertStringContainsString('012345', $html);
    }

    public function test_password_reset_email_uses_project_branded_template(): void
    {
        Notification::fake();
        $user = User::factory()->create(['name' => 'Adaeze']);

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        $this->assertSame(Password::RESET_LINK_SENT, $status);
        Notification::assertSentTo($user, ResetPassword::class);

        $html = view('emails.reset-password', [
            'resetUrl' => 'https://aldidsbuy.test/reset-password/token123',
            'userName' => 'Adaeze',
            'expiryMinutes' => 60,
        ])->render();

        $this->assertStringContainsString('#a8872a', $html);
        $this->assertStringContainsString('Reset your password', $html);
        $this->assertStringContainsString('expires in 60 minutes', $html);
    }

    public function test_notification_to_mail_renders_branded_view(): void
    {
        $user = User::factory()->create(['name' => 'Adaeze']);

        $verifyMail = (new VerifyEmail)->toMail($user);
        $this->assertSame('Verify your email address', $verifyMail->subject);
        $this->assertStringContainsString('ALDIDSBUY', $verifyMail->render());

        $resetMail = (new ResetPassword('token123'))->toMail($user);
        $this->assertSame('Reset your password', $resetMail->subject);
        $this->assertStringContainsString('#a8872a', $resetMail->render());
    }
}
