<?php
declare(strict_types=1);

// Minimal HS256 JWT implementation

function b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function b64url_decode(string $data): string
{
    $remainder = strlen($data) % 4;
    if ($remainder) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    return base64_decode(strtr($data, '-_', '+/'));
}

function jwt_sign(array $payload, string $secret, string $alg = 'HS256'): string
{
    $header = ['typ' => 'JWT', 'alg' => $alg];
    $header_b64 = b64url_encode(json_encode($header));
    $payload_b64 = b64url_encode(json_encode($payload));
    $input = $header_b64 . '.' . $payload_b64;
    $sig = hash_hmac('sha256', $input, $secret, true);
    $sig_b64 = b64url_encode($sig);
    return $input . '.' . $sig_b64;
}

function jwt_verify(string $token, string $secret): array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        throw new Exception('Malformed token', 401);
    }
    [$h, $p, $s] = $parts;
    $calc = b64url_encode(hash_hmac('sha256', $h . '.' . $p, $secret, true));
    if (!hash_equals($calc, $s)) {
        throw new Exception('Invalid signature', 401);
    }
    $payload = json_decode(b64url_decode($p), true);
    if (!$payload) {
        throw new Exception('Invalid payload', 401);
    }
    if (isset($payload['exp']) && time() >= (int)$payload['exp']) {
        throw new Exception('Token expired', 401);
    }
    return $payload;
}
