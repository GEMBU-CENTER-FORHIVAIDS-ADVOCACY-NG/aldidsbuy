<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPassword extends BaseResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Reset your password')
            ->view('emails.reset-password', [
                'resetUrl' => $this->resetUrl($notifiable),
                'userName' => $notifiable->name ?? null,
                'expiryMinutes' => config('auth.passwords.users.expire', 60),
            ]);
    }
}
