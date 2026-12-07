<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'RescMe')</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f5f7; color: #242a32; font-family: Arial, sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f4f5f7;">
        <tr>
            <td align="center" style="padding: 32px 16px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden;">
                    <tr>
                        <td align="center" style="padding: 28px 24px; background-color: #ffffff; border-bottom: 1px solid #e5e7eb;">
                            <a href="{{ config('app.url') }}" style="display: inline-block;">
                                <img src="{{ asset(Vite::asset('resources/images/rescme-logo.png')) }}" alt="RescMe" width="230" style="display: block; width: 230px; max-width: 100%; height: auto; border: 0;">
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 36px 32px; font-size: 16px; line-height: 1.6;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding: 24px 32px; background-color: #242a32; color: #ffffff; font-size: 13px; line-height: 1.5;">
                            <p style="margin: 0 0 10px;">{{ __('emails.layout.footer') }}</p>
                            <a href="{{ config('app.url') }}" style="color: #ff5155; text-decoration: none; font-weight: bold;">{{ __('emails.layout.website') }}</a>
                            <p style="margin: 12px 0 0; color: #cbd5e1;">© {{ now()->year }} RescMe</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
