@extends('emails.layout')

@section('content')
    <h1 class="email-heading" style="font-family:Arial,Helvetica,sans-serif;font-size:20px;font-weight:800;color:#3a362e;margin:0 0 12px;">Verify your email address</h1>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.65;color:#635d52;margin:0 0 14px;">
        Hello{{ $userName ? ' '.$userName : '' }},
    </p>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.65;color:#635d52;margin:0 0 22px;">
        Thanks for creating your {{ config('app.name') }} account. Enter this one-time code on the verification page to confirm your email address and finish setting up your workspace. It expires in 10 minutes — if it expires, request a new code from that page.
    </p>
    <table role="presentation" align="center" cellpadding="0" cellspacing="0" style="margin:0 auto 22px;">
        <tr>
            <td align="center" style="background-color:#f2f0eb;border:1px solid #d9d3c5;border-top:3px solid #a8872a;border-radius:0 0 3px 3px;padding:18px 34px;">
                <div style="font-family:Arial,Helvetica,sans-serif;font-size:10px;font-weight:700;letter-spacing:0.3em;color:#9c958a;margin-bottom:6px;">YOUR CODE</div>
                <div style="font-family:'Courier New',Courier,monospace;font-size:34px;font-weight:700;letter-spacing:0.35em;color:#3a362e;">{{ $code }}</div>
            </td>
        </tr>
    </table>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#9c958a;margin:0 0 10px;">
        Never share this code with anyone. {{ config('app.name') }} will never ask for it outside the verification page.
    </p>
    <p class="email-body" style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#9c958a;margin:0;">
        If you did not create an account, you can safely ignore this email.
    </p>
@endsection
