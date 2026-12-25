<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

function send_mail(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): bool
{
    $cfg = require __DIR__ . '/../config/mail.php';
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $cfg['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $cfg['username'];
        $mail->Password = $cfg['password'];
        $secure = strtolower((string) ($cfg['secure'] ?? 'tls'));
        $mail->SMTPSecure = $secure === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) ($cfg['port'] ?? 587);
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';
        $mail->Encoding = 'base64';

        $fromEmail = trim((string) ($cfg['from_email'] ?? 'no-reply@nextgeninnovations.com.np'));
        $fromName = trim((string) ($cfg['from_name'] ?? 'TRUNK Store'));
        $replyTo = trim((string) ($cfg['reply_to'] ?? $fromEmail));

        $mail->setFrom($fromEmail, $fromName);
        if ($replyTo !== '') {
            $mail->addReplyTo($replyTo, $fromName);
        }
        $mail->addAddress($toEmail, $toName);
        $mail->addCustomHeader('X-Auto-Response-Suppress', 'All');

        $plain = trim($textBody) !== ''
            ? $textBody
            : trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $htmlBody)), ENT_QUOTES, 'UTF-8'));

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $plain;

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('TRUNK Mail failed: ' . $mail->ErrorInfo);
        return false;
    }
}
