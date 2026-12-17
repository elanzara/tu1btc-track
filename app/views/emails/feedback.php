<?php
/** @var string $nombre */
/** @var string $autor */
/** @var string $mensaje */
/** @var string $link */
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
                        <p style="margin:0 0 18px;font-size:15px;line-height:1.5;color:#374151;"><strong><?= e($autor) ?></strong> te dejó un nuevo feedback:</p>
                        <div style="margin:0 0 24px;padding:16px 18px;border-left:4px solid #ff9000;background:#fff7ed;border-radius:8px;font-size:15px;line-height:1.6;color:#111;"><?= nl2br(e($mensaje)) ?></div>
                        <div style="text-align:center;margin:0 0 8px;">
                            <a href="<?= e($link) ?>" style="display:inline-block;padding:12px 28px;border-radius:50px;background:#ff9000;color:#ffffff;font-weight:bold;text-decoration:none;font-size:15px;">Ver mis feedbacks</a>
                        </div>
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
