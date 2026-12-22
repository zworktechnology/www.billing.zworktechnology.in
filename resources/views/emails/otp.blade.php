<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Verification code</title></head>
<body style="margin:0;padding:32px 16px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:460px;background:#ffffff;border-radius:10px;border:1px solid #dedee2;border-top:4px solid #0c6b4e">
                <tr><td style="padding:32px">
                    <p style="margin:0 0 6px;font-size:13px;color:#5b5b63">{{ config('app.name') }}</p>
                    <h1 style="margin:0 0 16px;font-size:20px">Your verification code</h1>
                    <p style="margin:0 0 20px;font-size:15px;line-height:1.5">Use this code to {{ $purpose->reason() }}. It expires in {{ $minutes }} minutes and can be used once.</p>
                    <p style="margin:0 0 20px;padding:16px;border-radius:8px;background:#ececef;color:#18181b;text-align:center;font-size:30px;font-weight:bold;letter-spacing:10px;font-family:'Courier New',monospace">{{ $code }}</p>
                    <p style="margin:0;font-size:13px;line-height:1.5;color:#5b5b63">If you didn't ask for this, don't share the code with anyone and change your password.</p>
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
