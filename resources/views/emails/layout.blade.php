<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<style>
    body { margin: 0; padding: 0; word-spacing: normal; background-color: #edeae4; }
    table { border-collapse: collapse; }
    img { border: 0; height: auto; line-height: 100%; outline: none; text-decoration: none; }
    @media (prefers-color-scheme: dark) {
        .email-bg { background-color: #0d0c0a !important; }
        .email-card { background-color: #1a1815 !important; border-color: rgba(255,255,255,.12) !important; }
        .email-heading { color: #d4cfc4 !important; }
        .email-body { color: #a8a294 !important; }
        .email-word { color: #c9a43a !important; }
        .email-footer { color: #5a554c !important; }
    }
</style>
</head>
<body class="email-bg" style="margin:0;padding:0;background-color:#edeae4;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#edeae4;">
    <tr>
        <td align="center" style="padding:32px 16px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;">
                <tr>
                    <td align="center" style="padding-bottom:20px;">
                        <img src="{{ rtrim(config('app.url'), '/') }}/images/logo-192.png" width="56" height="56" alt="AldidsBuy" style="display:block;margin:0 auto 10px;border-radius:10px;">
                        <div class="email-word" style="font-family:Arial,Helvetica,sans-serif;font-size:20px;font-weight:800;letter-spacing:0.18em;color:#8e7222;">ALDIDSBUY</div>
                        <div style="font-family:Arial,Helvetica,sans-serif;font-size:9px;letter-spacing:0.35em;color:#9c958a;margin-top:5px;">SUPERMARKET&nbsp;MANAGEMENT</div>
                    </td>
                </tr>
                <tr>
                    <td class="email-card" style="background-color:#ffffff;border:1px solid #d9d3c5;border-top:3px solid #a8872a;border-radius:0 0 3px 3px;padding:28px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                            <tr>
                                <td style="border:1px solid rgba(168,135,42,0.28);padding:26px 24px;">
                                    @yield('content')
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td align="center" class="email-footer" style="padding-top:18px;font-family:Arial,Helvetica,sans-serif;font-size:11px;line-height:1.6;color:#9c958a;">
                        {{ config('app.name') }} — Supermarket Management System<br>
                        This is an automated message, please do not reply.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
