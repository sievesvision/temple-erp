<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $groupName }}</title></head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;">
        <tr><td style="padding:20px 24px;border-bottom:1px solid #e2e8f0;">
            <strong style="font-size:16px;">{{ $temple['name'] ?? config('app.name') }}</strong>
            <div style="font-size:12px;color:#64748b;margin-top:2px;">To: {{ $groupName }}</div>
        </td></tr>
        <tr><td style="padding:24px;font-size:15px;line-height:1.6;">{!! nl2br(e($bodyText)) !!}</td></tr>
        <tr><td style="padding:16px 24px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">
            You are receiving this as part of the {{ $groupName }} group at {{ $temple['name'] ?? config('app.name') }}.
        </td></tr>
    </table>
</body>
</html>
