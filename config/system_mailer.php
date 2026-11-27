<?php
function create_system_mailer(array $settings): \PHPMailer\PHPMailer\PHPMailer
{
    $required = [
        'mail_smtp_host',
        'mail_smtp_port',
        'mail_smtp_username',
        'mail_smtp_password',
        'mail_from_email',
        'mail_from_name',
    ];
    foreach ($required as $key) {
        if (trim($settings[$key] ?? '') === '') {
            throw new RuntimeException('SMTP configuration is incomplete.');
        }
    }

    if (!filter_var($settings['mail_from_email'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('The configured sender email address is invalid.');
    }

    $port = filter_var($settings['mail_smtp_port'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    if ($port === false) {
        throw new RuntimeException('The configured SMTP port is invalid.');
    }

    $encryption = $settings['mail_smtp_encryption'] ?? 'tls';
    if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
        throw new RuntimeException('The configured SMTP encryption is invalid.');
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $settings['mail_smtp_host'];
    $mail->SMTPAuth = true;
    $mail->Username = $settings['mail_smtp_username'];
    $mail->Password = $settings['mail_smtp_password'];
    $mail->SMTPSecure = $encryption === 'ssl'
        ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
        : ($encryption === 'tls' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : '');
    $mail->SMTPAutoTLS = $encryption === 'tls';
    $mail->Port = $port;
    $mail->Timeout = 15;
    $mail->setFrom($settings['mail_from_email'], $settings['mail_from_name']);

    return $mail;
}