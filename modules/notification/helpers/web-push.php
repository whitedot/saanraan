<?php

declare(strict_types=1);

function sr_notification_web_push_base64url_encode(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function sr_notification_web_push_base64url_decode(string $value): string
{
    $decoded = base64_decode(strtr(rtrim($value, '='), '-_', '+/'), true);
    return is_string($decoded) ? $decoded : '';
}

function sr_notification_web_push_crypto_available(): bool
{
    return function_exists('openssl_pkey_derive')
        && function_exists('openssl_encrypt')
        && in_array('aes-128-gcm', openssl_get_cipher_methods(), true);
}

function sr_notification_web_push_new_private_key(): string
{
    $key = openssl_pkey_new([
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name' => 'prime256v1',
    ]);
    $pem = '';
    if ($key === false || !openssl_pkey_export($key, $pem)) {
        return '';
    }

    return (string) $pem;
}

// P-256 공개키를 브라우저가 쓰는 65바이트 비압축 좌표(0x04 || X || Y)로 바꾼다.
function sr_notification_web_push_public_key(string $privateKeyPem): string
{
    $key = $privateKeyPem !== '' ? openssl_pkey_get_private($privateKeyPem) : false;
    $details = $key !== false ? openssl_pkey_get_details($key) : false;
    if (!is_array($details) || !isset($details['ec']['x'], $details['ec']['y']) || (string) ($details['ec']['curve_name'] ?? '') !== 'prime256v1') {
        return '';
    }

    return "\x04"
        . str_pad((string) $details['ec']['x'], 32, "\x00", STR_PAD_LEFT)
        . str_pad((string) $details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
}

function sr_notification_web_push_public_key_pem(string $publicKey): string
{
    $subjectPublicKeyInfoPrefix = (string) hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
    return "-----BEGIN PUBLIC KEY-----\n"
        . chunk_split(base64_encode($subjectPublicKeyInfoPrefix . $publicKey), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
}

function sr_notification_web_push_vapid_private_key(array $settings): string
{
    return (string) sr_notification_secret_decrypt((string) ($settings['web_push_vapid_private_key'] ?? ''), 'notification-web-push-vapid');
}

function sr_notification_web_push_application_server_key(array $settings): string
{
    if (!sr_notification_web_push_crypto_available()) {
        return '';
    }

    $publicKey = sr_notification_web_push_public_key(sr_notification_web_push_vapid_private_key($settings));
    return $publicKey !== '' ? sr_notification_web_push_base64url_encode($publicKey) : '';
}

// 서버 키가 바뀌면 기존 기기 연결이 모두 끊기므로 사용할 수 있는 키가 없을 때만 만든다.
function sr_notification_web_push_ensure_vapid_key(PDO $pdo): bool
{
    if (sr_notification_web_push_application_server_key(sr_notification_settings($pdo)) !== '') {
        return true;
    }
    if (!sr_notification_web_push_crypto_available()) {
        return false;
    }

    $ciphertext = sr_notification_secret_encrypt(sr_notification_web_push_new_private_key(), 'notification-web-push-vapid');
    if ($ciphertext === '') {
        return false;
    }
    sr_notification_save_module_runtime_setting($pdo, 'web_push_vapid_private_key', $ciphertext, 'string');

    return sr_notification_web_push_application_server_key(sr_notification_settings($pdo)) !== '';
}

function sr_notification_web_push_endpoint_url_is_allowed(string $url): bool
{
    if ($url === '' || strlen($url) > 1000 || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts)
        || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['fragment'])
        || (isset($parts['port']) && (int) $parts['port'] !== 443)
    ) {
        return false;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    return $host === 'fcm.googleapis.com'
        || $host === 'updates.push.services.mozilla.com'
        || preg_match('/\A[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:push\.apple|notify\.windows)\.com\z/', $host) === 1;
}

// 브라우저 구독 JSON을 검증한 뒤 저장과 fingerprint에 쓸 고정 순서 JSON으로 만든다.
function sr_notification_web_push_normalize_subscription(string $value): string
{
    $subscription = strlen($value) <= 2000 ? json_decode($value, true) : null;
    if (!is_array($subscription)
        || !is_string($subscription['endpoint'] ?? null)
        || !is_array($subscription['keys'] ?? null)
        || !is_string($subscription['keys']['p256dh'] ?? null)
        || !is_string($subscription['keys']['auth'] ?? null)
    ) {
        return '';
    }

    $publicKey = sr_notification_web_push_base64url_decode($subscription['keys']['p256dh']);
    $authSecret = sr_notification_web_push_base64url_decode($subscription['keys']['auth']);
    if (!sr_notification_web_push_endpoint_url_is_allowed($subscription['endpoint'])
        || strlen($publicKey) !== 65
        || $publicKey[0] !== "\x04"
        || strlen($authSecret) !== 16
        || !function_exists('openssl_pkey_get_public')
        || openssl_pkey_get_public(sr_notification_web_push_public_key_pem($publicKey)) === false
    ) {
        return '';
    }

    return (string) json_encode([
        'endpoint' => $subscription['endpoint'],
        'keys' => [
            'p256dh' => sr_notification_web_push_base64url_encode($publicKey),
            'auth' => sr_notification_web_push_base64url_encode($authSecret),
        ],
    ], JSON_UNESCAPED_SLASHES);
}

// RFC 8291(aes128gcm) 본문을 만든다. 임시 키와 salt는 호출마다 새로 만들며 인자는 표준 예제 검증에만 쓴다.
function sr_notification_web_push_encrypt(string $plaintext, string $userPublicKey, string $authSecret, string $privateKeyPem = '', string $salt = ''): string
{
    $privateKeyPem = $privateKeyPem !== '' ? $privateKeyPem : sr_notification_web_push_new_private_key();
    $salt = $salt !== '' ? $salt : random_bytes(16);
    $serverPublicKey = sr_notification_web_push_public_key($privateKeyPem);
    if ($serverPublicKey === '' || strlen($plaintext) > 3993) {
        return '';
    }

    $sharedSecret = openssl_pkey_derive(sr_notification_web_push_public_key_pem($userPublicKey), $privateKeyPem, 32);
    if (!is_string($sharedSecret)) {
        return '';
    }

    $inputKey = hash_hkdf('sha256', $sharedSecret, 32, "WebPush: info\x00" . $userPublicKey . $serverPublicKey, $authSecret);
    $contentKey = hash_hkdf('sha256', $inputKey, 16, "Content-Encoding: aes128gcm\x00", $salt);
    $nonce = hash_hkdf('sha256', $inputKey, 12, "Content-Encoding: nonce\x00", $salt);
    $tag = '';
    $ciphertext = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $contentKey, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if (!is_string($ciphertext)) {
        return '';
    }

    return $salt . pack('N', 4096) . chr(strlen($serverPublicKey)) . $serverPublicKey . $ciphertext . $tag;
}

// OpenSSL의 DER 서명을 JWT ES256이 요구하는 64바이트 R || S로 바꾼다.
function sr_notification_web_push_raw_signature(string $der): string
{
    $raw = '';
    $offset = 2;
    for ($i = 0; $i < 2; $i++) {
        $length = ord($der[$offset + 1]);
        $raw .= str_pad(ltrim(substr($der, $offset + 2, $length), "\x00"), 32, "\x00", STR_PAD_LEFT);
        $offset += 2 + $length;
    }

    return $raw;
}

function sr_notification_web_push_authorization(string $endpointUrl, string $privateKeyPem, string $subject): string
{
    $publicKey = sr_notification_web_push_public_key($privateKeyPem);
    if ($publicKey === '') {
        return '';
    }

    $unsigned = sr_notification_web_push_base64url_encode('{"typ":"JWT","alg":"ES256"}') . '.'
        . sr_notification_web_push_base64url_encode((string) json_encode([
            'aud' => 'https://' . strtolower((string) parse_url($endpointUrl, PHP_URL_HOST)),
            'exp' => time() + 43200,
            'sub' => $subject,
        ], JSON_UNESCAPED_SLASHES));
    $signature = '';
    if (!openssl_sign($unsigned, $signature, $privateKeyPem, OPENSSL_ALGO_SHA256)) {
        return '';
    }

    return 'vapid t=' . $unsigned . '.' . sr_notification_web_push_base64url_encode(sr_notification_web_push_raw_signature($signature))
        . ', k=' . sr_notification_web_push_base64url_encode($publicKey);
}

function sr_notification_web_push_payload(array $delivery, array $site, int $accountId): array
{
    $body = (string) ($delivery['body_text'] ?? '');
    if ((string) ($delivery['body_format'] ?? 'plain') === 'markdown' && ($GLOBALS['pdo'] ?? null) instanceof PDO) {
        $body = sr_markdown_plain_text_for_body($GLOBALS['pdo'], $body);
    } else {
        $body = trim(strip_tags($body));
    }
    $notificationId = (int) ($delivery['notification_id'] ?? 0);
    $readToken = sr_notification_read_token($notificationId, $accountId);
    $linkUrl = '/account/notifications' . ($readToken !== '' ? '/read?id=' . (string) $notificationId . '&token=' . $readToken : '');

    return [
        'title' => sr_notification_clean_single_line((string) ($delivery['title'] ?? '알림'), 160),
        'body' => sr_notification_clean_text($body, 300),
        'url' => sr_notification_absolute_link_url($site, $linkUrl),
        'tag' => 'notification-' . (string) $notificationId,
    ];
}

function sr_notification_web_push_send(string $subscriptionJson, array $payload, array $settings, array $site): array
{
    $subscription = json_decode(sr_notification_web_push_normalize_subscription($subscriptionJson), true);
    $privateKeyPem = sr_notification_web_push_vapid_private_key($settings);
    if (!is_array($subscription) || $privateKeyPem === '') {
        return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'provider_unavailable'];
    }

    $endpointUrl = (string) $subscription['endpoint'];
    $body = sr_notification_web_push_encrypt(
        (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
        sr_notification_web_push_base64url_decode((string) $subscription['keys']['p256dh']),
        sr_notification_web_push_base64url_decode((string) $subscription['keys']['auth'])
    );
    $authorization = sr_notification_web_push_authorization($endpointUrl, $privateKeyPem, sr_notification_absolute_link_url($site, '/'));
    if ($body === '' || $authorization === '') {
        return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'payload_encode_failed'];
    }

    return sr_notification_http_post($endpointUrl, $body, [
        'Content-Type: application/octet-stream',
        'Content-Encoding: aes128gcm',
        'TTL: 86400',
        'Authorization: ' . $authorization,
    ], (int) ($settings['email_timeout_seconds'] ?? 10));
}
