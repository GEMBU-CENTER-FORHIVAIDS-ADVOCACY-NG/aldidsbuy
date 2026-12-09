<?php

namespace App\Notifications;

use App\Services\EmailOtpService;
use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmail extends BaseVerifyEmail
{
    public function __construct(public ?string $code = null) {}

    public function toMail($notifiable): MailMessage
    {
        // Fallback for sends that bypass User::sendEmailVerificationNotification().
        $this->code ??= app(EmailOtpService::class)->generate($notifiable);

        return (new MailMessage)
            ->subject('Verify your email address')
            ->view('emails.verify-email', [
                'code' => $this->code,
                'userName' => $notifiable->name ?? null,
            ]);
    }
}
