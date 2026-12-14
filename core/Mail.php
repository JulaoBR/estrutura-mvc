<?php

namespace core;

use config\Config;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Envio de e-mail por SMTP, configurado no .env do domínio (MAIL_*).
 * Lança exceção se não conseguir enviar.
 *
 * Mail::send('fulano@empresa.com', 'Assunto', '<p>Corpo em HTML</p>');
 */
class Mail
{
    public static function send(string $to, string $subject, string $html): void
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) Config::get('MAIL_HOST');
        $mail->Port = (int) Config::get('MAIL_PORT', 587);
        $mail->SMTPSecure = (string) Config::get('MAIL_ENCRYPTION', 'tls'); // tls, ssl ou vazio
        $mail->SMTPAutoTLS = $mail->SMTPSecure !== '';

        $usuario = (string) Config::get('MAIL_USERNAME');
        if ($usuario !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $usuario;
            $mail->Password = (string) Config::get('MAIL_PASSWORD');
        }

        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom((string) Config::get('MAIL_FROM'), (string) Config::get('MAIL_FROM_NAME', ''));
        $mail->addAddress($to);
        $mail->isHTML();
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], "\n", $html))));

        $mail->send();
    }
}
