<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

/** Envía un email HTML (con alternativa en texto). Devuelve false si falla; el detalle queda en el log de errores. */
function send_mail(string $toEmail, string $toName, string $subject, string $html, string $text): bool
{
    if (config('mail.driver') === 'log') {
        $entry = sprintf(
            "==== %s ====\nPara: %s <%s>\nAsunto: %s\n\n%s\n\n",
            date('Y-m-d H:i:s'), $toName, $toEmail, $subject, $text
        );
        $dir = APP_ROOT . '/storage';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host     = config('mail.host');
        $mail->Port     = (int) config('mail.port');
        $mail->SMTPAuth = config('mail.username') !== '';
        $mail->Username = config('mail.username');
        $mail->Password = config('mail.password');
        $encryption = config('mail.encryption');
        if ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure  = '';
            $mail->SMTPAutoTLS = false;
        }
        $mail->Timeout = 15;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;

        $mail->setFrom(config('mail.from_email'), config('mail.from_name'));
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body    = $html;
        $mail->AltBody = $text;

        return $mail->send();
    } catch (MailException $ex) {
        error_log('[mail] Error enviando a ' . $toEmail . ': ' . $mail->ErrorInfo);
        return false;
    }
}
