@extends('emails.layout')

@section('content')
    <h1 class="email-heading" style="font-family:Arial,Helvetica,sans-serif;font-size:20px;font-weight:800;color:#3a362e;margin:0 0 12px;">Reset your password</h1>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.65;color:#635d52;margin:0 0 14px;">
        Hello{{ $userName ? ' '.$userName : '' }},
    </p>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.65;color:#635d52;margin:0 0 24px;">
        We received a request to reset the password for your {{ config('app.name') }} account. Use the button below to choose a new password. This link expires in {{ $expiryMinutes }} minutes.
    </p>
    <table role="presentation" align="center" cellpadding="0" cellspacing="0" style="margin:0 auto 24px;">
        <tr>
            <td bgcolor="#a8872a" style="border-radius:3px;border:1px solid #8e7222;">
                <a href="{{ $resetUrl }}" target="_blank" style="display:inline-block;padding:12px 30px;font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;">Reset password</a>
            </td>
        </tr>
    </table>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#9c958a;margin:0 0 10px;">
        Button not working? Copy and paste this link into your browser:
    </p>
    <p style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;margin:0 0 18px;word-break:break-all;">
        <a href="{{ $resetUrl }}" target="_blank" style="color:#8e7222;text-decoration:underline;">{{ $resetUrl }}</a>
    </p>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#9c958a;margin:0;">
        If you did not request a password reset, no further action is required — your password will remain unchanged.
    </p>
@endsection
