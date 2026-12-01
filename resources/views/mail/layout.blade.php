<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0; padding:0; background:#f1f5f9; font-family:Arial, Helvetica, sans-serif; color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9; padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; background:#ffffff; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden;">
                    <tr>
                        <td style="padding:18px 24px; background:#0f172a; color:#ffffff;">
                            <span style="font-size:17px; font-weight:bold;">{{ $company['name'] }}</span>
                        </td>
                    </tr>
                    @yield('body')
                    <tr>
                        <td style="padding:16px 24px; border-top:1px solid #e2e8f0; font-size:12px; line-height:18px; color:#64748b;">
                            You receive this email because you are a user of {{ $company['name'] }} in Cold-Chain Alerts.
                            @if ($company['contact_email'])
                                <br>Questions? Write to <a href="mailto:{{ $company['contact_email'] }}" style="color:#2563eb;">{{ $company['contact_email'] }}</a>.
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
