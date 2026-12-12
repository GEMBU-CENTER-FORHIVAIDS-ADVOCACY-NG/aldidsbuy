@extends('emails.layout')

@section('content')
    <h1 class="email-heading" style="font-family:Arial,Helvetica,sans-serif;font-size:20px;font-weight:800;color:#3a362e;margin:0 0 12px;">You've been invited to {{ $shopName }}</h1>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.65;color:#635d52;margin:0 0 14px;">
        {{ $inviterName ? $inviterName.' invited you' : 'You were invited' }} to join <strong>{{ $shopName }}</strong> on {{ config('app.name') }} as a <strong>{{ ucfirst(str_replace('_', ' ', $role)) }}</strong>.
    </p>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.65;color:#635d52;margin:0 0 22px;">
        Accept the invitation to finish setting up your account and start working in the shop. This link is unique to your email address and expires {{ $expiresAtLabel }}.
    </p>
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 22px;">
        <tr>
            <td style="border-radius:3px;background-color:#a8872a;">
                <a href="{{ $url }}" style="display:inline-block;padding:12px 22px;font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;color:#ffffff;text-decoration:none;">Accept invitation</a>
            </td>
        </tr>
    </table>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#9c958a;margin:0 0 10px;">
        Button not working? Copy this link into your browser:<br>
        <a href="{{ $url }}" style="color:#8e7222;word-break:break-all;">{{ $url }}</a>
    </p>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#9c958a;margin:0;">
        If you were not expecting this invitation, you can safely ignore this email — nobody will be added to the shop.
    </p>
@endsection
