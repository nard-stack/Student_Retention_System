<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

/**
 * Send an email using the Gmail API.
 *
 * Required Railway Variables:
 * GOOGLE_CLIENT_ID
 * GOOGLE_CLIENT_SECRET
 * GOOGLE_REFRESH_TOKEN
 * GOOGLE_SENDER_EMAIL
 */

function send_gmail_api_email(
    string $to,
    string $subject,
    string $htmlBody,
    string $plainBody = ''
): void {

    $clientId = getenv('GOOGLE_CLIENT_ID');
    $clientSecret = getenv('GOOGLE_CLIENT_SECRET');
    $refreshToken = getenv('GOOGLE_REFRESH_TOKEN');
    $senderEmail = getenv('GOOGLE_SENDER_EMAIL');

    $required = [
        'GOOGLE_CLIENT_ID' => $clientId,
        'GOOGLE_CLIENT_SECRET' => $clientSecret,
        'GOOGLE_REFRESH_TOKEN' => $refreshToken,
        'GOOGLE_SENDER_EMAIL' => $senderEmail,
    ];

    foreach ($required as $name => $value) {
        if (!$value || trim($value) === '') {
            throw new RuntimeException(
                "Missing required Gmail API configuration: " . $name
            );
        }
    }

    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Invalid recipient email address.');
    }

    if (!filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Invalid sender email address.');
    }

    $clientClass = 'Google\\Client';
    if (!class_exists($clientClass)) {
        throw new RuntimeException(
            'Google API PHP Client is not installed or could not be autoloaded.'
        );
    }

    $client = new $clientClass();

    $client->setClientId($clientId);
    $client->setClientSecret($clientSecret);
    $client->setScopes([
        'https://www.googleapis.com/auth/gmail.send'
    ]);

    // Obtain a fresh access token using the refresh token.
    $token = $client->fetchAccessTokenWithRefreshToken($refreshToken);

    if (isset($token['error'])) {
        throw new RuntimeException(
            'Gmail API authentication failed: ' .
            ($token['error_description'] ?? $token['error'])
        );
    }

    $client->setAccessToken($token);

    $gmailServiceClass = 'Google\\Service\\Gmail';
    if (!class_exists($gmailServiceClass)) {
        throw new RuntimeException(
            'Google Gmail API service is not installed or could not be autoloaded.'
        );
    }

    $gmail = new $gmailServiceClass($client);

    // Prepare the email content.
    $boundary = uniqid('gmail_boundary_');

    $encodedSubject = '=?UTF-8?B?' .
        base64_encode($subject) . '?=';

    $plainBody = $plainBody !== ''
        ? $plainBody
        : trim(strip_tags($htmlBody));

    $rawMessage =
        "To: {$to}\r\n" .
        "From: {$senderEmail}\r\n" .
        "Subject: {$encodedSubject}\r\n" .
        "MIME-Version: 1.0\r\n" .
        "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n\r\n" .

        "--{$boundary}\r\n" .
        "Content-Type: text/plain; charset=UTF-8\r\n" .
        "Content-Transfer-Encoding: base64\r\n\r\n" .
        chunk_split(base64_encode($plainBody)) .

        "--{$boundary}\r\n" .
        "Content-Type: text/html; charset=UTF-8\r\n" .
        "Content-Transfer-Encoding: base64\r\n\r\n" .
        chunk_split(base64_encode($htmlBody)) .

        "--{$boundary}--";

    // Gmail API requires base64url encoding.
    $encodedMessage = rtrim(
        strtr(base64_encode($rawMessage), '+/', '-_'),
        '='
    );

    $messageClass = 'Google\\Service\\Gmail\\Message';
    if (!class_exists($messageClass)) {
        throw new RuntimeException(
            'Google Gmail API message class is not installed or could not be autoloaded.'
        );
    }

    $message = new $messageClass();
    $message->setRaw($encodedMessage);

    // Send through the authenticated Gmail account.
    $gmail->users_messages->send('me', $message);
}
