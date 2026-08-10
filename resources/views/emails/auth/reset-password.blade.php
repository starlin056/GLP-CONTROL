<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>Restablece tu contraseña · {{ $appName }}</title>
</head>
<body style="margin:0;padding:0;background-color:#eef3f8;color:#0f172a;font-family:'Segoe UI',Arial,sans-serif;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">
        Usa este enlace seguro para restablecer tu contraseña de {{ $appName }}. Vence en {{ $expiresIn }} minutos.
    </div>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;background-color:#eef3f8;">
        <tr>
            <td align="center" style="padding:32px 14px;">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;border-collapse:separate;background-color:#ffffff;border:1px solid #dbe5f0;border-radius:22px;overflow:hidden;box-shadow:0 16px 40px rgba(15,23,42,.10);">
                    <tr>
                        <td style="padding:0;background-color:#020617;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="padding:28px 34px 22px;">
                                        <p style="margin:0;color:#ffffff;font-size:21px;font-weight:900;letter-spacing:-.5px;">
                                            GLP <span style="color:#34d399;">CONTROL</span>
                                        </p>
                                        <p style="margin:5px 0 0;color:#94a3b8;font-size:11px;font-weight:700;letter-spacing:1.7px;text-transform:uppercase;">
                                            Seguridad de la cuenta
                                        </p>
                                    </td>
                                    <td width="92" align="center" style="padding:22px 28px 18px 0;">
                                        <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                            <tr>
                                                <td align="center" width="52" height="52" style="width:52px;height:52px;background-color:#0f2747;border:1px solid #1d4ed8;border-radius:16px;color:#60a5fa;font-size:24px;font-weight:900;">
                                                    &#128274;
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="2" style="height:5px;background-color:#2563eb;font-size:0;line-height:0;">&nbsp;</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:38px 34px 32px;">
                            <p style="margin:0 0 10px;color:#2563eb;font-size:11px;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;">
                                Solicitud protegida
                            </p>
                            <h1 style="margin:0;color:#0f172a;font-size:30px;line-height:1.18;font-weight:900;letter-spacing:-.8px;">
                                Restablece tu contraseña
                            </h1>
                            <p style="margin:22px 0 0;color:#334155;font-size:16px;line-height:1.7;">
                                @if ($userName !== '')
                                    Hola, <strong style="color:#0f172a;">{{ $userName }}</strong>.
                                @else
                                    Hola.
                                @endif
                                Recibimos una solicitud para crear una nueva contraseña para tu cuenta de {{ $appName }}.
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:26px 0;">
                                <tr>
                                    <td align="center" style="border-radius:12px;background-color:#2563eb;">
                                        <a href="{{ $resetUrl }}" style="display:block;padding:15px 24px;color:#ffffff;text-decoration:none;font-size:15px;font-weight:800;letter-spacing:.1px;">
                                            Restablecer mi contraseña
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;margin:0 0 24px;background-color:#f0fdf4;border:1px solid #bbf7d0;border-radius:14px;">
                                <tr>
                                    <td width="48" valign="top" style="padding:18px 0 18px 18px;color:#059669;font-size:20px;font-weight:900;">&#10003;</td>
                                    <td style="padding:17px 18px 17px 8px;">
                                        <p style="margin:0;color:#065f46;font-size:13px;line-height:1.6;">
                                            <strong>Enlace temporal y seguro.</strong><br>
                                            Vence en {{ $expiresIn }} minutos y quedará invalidado cuando completes el cambio.
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;border-collapse:collapse;margin-bottom:24px;">
                                <tr>
                                    <td style="padding:11px 0;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.7px;">Cuenta</td>
                                    <td align="right" style="padding:11px 0;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:13px;font-weight:700;">{{ $email }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:11px 0;color:#64748b;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.7px;">Vigencia</td>
                                    <td align="right" style="padding:11px 0;color:#0f172a;font-size:13px;font-weight:700;">{{ $expiresIn }} minutos</td>
                                </tr>
                            </table>

                            <p style="margin:0;color:#64748b;font-size:13px;line-height:1.65;">
                                Si no solicitaste este cambio, puedes ignorar el mensaje. Tu contraseña actual seguirá funcionando y no realizaremos ninguna modificación.
                            </p>

                            <div style="margin-top:28px;padding-top:22px;border-top:1px solid #e2e8f0;">
                                <p style="margin:0 0 8px;color:#475569;font-size:12px;line-height:1.6;">
                                    Si el botón no funciona, copia y pega este enlace en tu navegador:
                                </p>
                                <p style="margin:0;word-break:break-all;color:#2563eb;font-size:11px;line-height:1.6;">
                                    <a href="{{ $resetUrl }}" style="color:#2563eb;text-decoration:underline;">{{ $resetUrl }}</a>
                                </p>
                            </div>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:24px 34px;background-color:#f8fafc;border-top:1px solid #e2e8f0;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td valign="top">
                                        <p style="margin:0;color:#0f172a;font-size:13px;font-weight:800;">{{ $appName }}</p>
                                        <p style="margin:5px 0 0;color:#94a3b8;font-size:11px;line-height:1.5;">Control operativo para estaciones de GLP</p>
                                    </td>
                                    <td align="right" valign="top">
                                        <p style="margin:0;color:#64748b;font-size:11px;">Soporte</p>
                                        <p style="margin:5px 0 0;font-size:11px;">
                                            <a href="mailto:{{ $supportEmail }}" style="color:#2563eb;text-decoration:none;">{{ $supportEmail }}</a>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>

                <p style="margin:18px 0 0;color:#94a3b8;font-size:10px;line-height:1.5;text-align:center;">
                    Este es un mensaje automático relacionado con la seguridad de tu cuenta.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
