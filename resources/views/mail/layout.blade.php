{{-- Shared e-mail layout: the same light blue palette as the portal, without animation. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subject ?? setting('company_name', 'Your Flight Hub Ltd') }}</title>
</head>
<body style="margin:0;padding:0;background:#e8f1fc;font-family:'Segoe UI',Arial,sans-serif;color:#0f1f3d;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e8f1fc;padding:28px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:22px;overflow:hidden;box-shadow:0 10px 30px rgba(47,111,237,.10);">
                    <tr>
                        <td style="height:8px;background:#1d479f;font-size:0;line-height:0;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:22px 28px 6px;">
                            @isset($message)
                                <img src="{{ $message->embed(\App\Support\Branding::emailLogoPath()) }}" width="130" alt="{{ setting('company_name', 'Your Flight Hub Ltd') }}" style="display:block;width:130px;height:auto;border:0;">
                            @else
                                <strong style="font-size:20px;color:#1d479f;">{{ setting('company_name', 'Your Flight Hub Ltd') }}</strong>
                            @endisset
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;font-size:15px;line-height:1.7;">
                            @yield('body')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:18px 28px;background:#f2f7fe;color:#5b6b86;font-size:13px;">
                            {{ setting('company_name', 'Your Flight Hub Ltd') }}@if (setting('company_email')) · {{ setting('company_email') }}@endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
