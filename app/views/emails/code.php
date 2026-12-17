<?php
/** @var string $nombre */
/** @var string $intro */
/** @var string $code */
/** @var int $ttl */
?>
<!doctype html>
<html lang="es">
<body style="margin:0;padding:0;background:#edf2f7;font-family:Arial,Helvetica,sans-serif;color:#111;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#edf2f7;padding:32px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:15px;overflow:hidden;">
                <tr>
                    <td style="background:#ff9000;background:linear-gradient(-45deg,#ff9000,#583302);padding:24px;text-align:center;color:#ffffff;font-size:22px;font-weight:bold;letter-spacing:1px;">
                        TU1BTC <span style="font-weight:normal;font-size:14px;letter-spacing:2px;">TRACK</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:32px 28px;">
                        <p style="margin:0 0 12px;font-size:16px;">Hola <?= e($nombre) ?>,</p>
                        <p style="margin:0 0 24px;font-size:15px;line-height:1.5;color:#374151;"><?= e($intro) ?></p>
                        <div style="text-align:center;margin:0 0 24px;">
                            <span style="display:inline-block;padding:14px 28px;border:2px solid #ff9000;border-radius:50px;background:#fff7ed;font-size:32px;font-weight:bold;letter-spacing:8px;color:#111;font-family:'Courier New',monospace;"><?= e($code) ?></span>
                        </div>
                        <p style="margin:0 0 8px;font-size:14px;color:#6b7280;">El código vence en <?= (int) $ttl ?> minutos.</p>
                        <p style="margin:0;font-size:14px;color:#6b7280;">Si no fuiste vos, ignorá este email y te recomendamos cambiar tu contraseña.</p>
                    </td>
                </tr>
                <tr>
                    <td style="background:#24262b;border-top:5px solid #ff9000;padding:16px;text-align:center;color:#bbbbbb;font-size:12px;">
                        © <?= date('Y') ?> <?= e(config('app.name')) ?> · Este es un mensaje automático, no lo respondas.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
