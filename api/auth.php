<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method(['POST']);
$pdo = db();

$path = $_GET['action'] ?? '';
$body = json_body();

switch ($path) {
    case 'register':
        // self-registration for sponsor/school
        $role = sanitize_string($body['role'] ?? '');
        if (!in_array($role, ['sponsor', 'school'], true)) {
            json_fail('Invalid role. Only sponsor or school can self-register.', 422);
        }
        $email = strtolower(sanitize_string($body['email'] ?? ''));
        $phone = sanitize_string($body['phone'] ?? '');
        $name = sanitize_string($body['name'] ?? '');
        $password = (string)($body['password'] ?? '');
        if (!$email && !$phone) json_fail('Email or phone is required', 422);
        if (!$name) json_fail('Name is required', 422);

        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email OR (phone IS NOT NULL AND phone = :phone) LIMIT 1');
        $stmt->execute(['email' => $email ?: null, 'phone' => $phone ?: null]);
        if ($stmt->fetch()) json_fail('User already exists', 409);

        $stmt = $pdo->prepare('INSERT INTO users(email, phone, password_hash, role, name, status, locale) VALUES (:email, :phone, :hash, :role, :name, :status, :locale)');
        $stmt->execute([
            'email' => $email ?: null,
            'phone' => $phone ?: null,
            'hash' => hash_password($password),
            'role' => $role,
            'name' => $name,
            'status' => 'pending',
            'locale' => $body['locale'] ?? 'sw',
        ]);

        json_ok(['message' => 'Registration submitted. Await admin approval.']);
    case 'request-otp':
        // request OTP for email or phone
        $email = strtolower(sanitize_string($body['email'] ?? ''));
        $phone = sanitize_string($body['phone'] ?? '');
        if (!$email && !$phone) json_fail('Email or phone is required', 422);
        $stmt = $pdo->prepare('SELECT * FROM users WHERE (email = :email AND email IS NOT NULL) OR (phone = :phone AND phone IS NOT NULL) LIMIT 1');
        $stmt->execute(['email' => $email ?: null, 'phone' => $phone ?: null]);
        $user = $stmt->fetch();
        if (!$user) json_fail('User not found', 404);

        $code = (string)random_int(100000, 999999);
        $expires = (new DateTime('+10 minutes'))->format('Y-m-d H:i:s');
        $stmt = $pdo->prepare('INSERT INTO otps(user_id, channel, code, expires_at) VALUES (:uid, :channel, :code, :exp)');
        $stmt->execute([
            'uid' => $user['id'],
            'channel' => $phone ? 'sms' : 'email',
            'code' => $code,
            'exp' => $expires,
        ]);

        // TODO: integrate with SMS/Email provider. For dev, return code.
        json_ok(['message' => 'OTP sent', 'dev_code' => $code]);
    case 'verify-otp':
        $email = strtolower(sanitize_string($body['email'] ?? ''));
        $phone = sanitize_string($body['phone'] ?? '');
        $code = sanitize_string($body['code'] ?? '');
        if (!$code || (!$email && !$phone)) json_fail('Code and identifier required', 422);
        $stmt = $pdo->prepare('SELECT * FROM users WHERE (email = :email AND email IS NOT NULL) OR (phone = :phone AND phone IS NOT NULL) LIMIT 1');
        $stmt->execute(['email' => $email ?: null, 'phone' => $phone ?: null]);
        $user = $stmt->fetch();
        if (!$user) json_fail('User not found', 404);
        if ($user['status'] !== 'approved') json_fail('Account not approved yet', 403);

        $stmt = $pdo->prepare('SELECT * FROM otps WHERE user_id = :uid AND code = :code AND used = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
        $stmt->execute(['uid' => $user['id'], 'code' => $code]);
        $otp = $stmt->fetch();
        if (!$otp) json_fail('Invalid or expired OTP', 401);

        $pdo->prepare('UPDATE otps SET used = 1 WHERE id = :id')->execute(['id' => $otp['id']]);

        // issue tokens
        $access = jwt_sign([
            'sub' => $user['id'],
            'email' => $user['email'],
            'role' => $user['role'],
            'exp' => time() + JWT_TTL_SECONDS,
        ], JWT_SECRET);

        $refreshToken = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO refresh_tokens(user_id, token, expires_at) VALUES (:uid, :tok, :exp)')->execute([
            'uid' => $user['id'],
            'tok' => $refreshToken,
            'exp' => (new DateTime("+" . JWT_REFRESH_TTL_SECONDS . " seconds"))->format('Y-m-d H:i:s'),
        ]);

        json_ok(['access_token' => $access, 'refresh_token' => $refreshToken, 'user' => ['id' => (int)$user['id'], 'role' => $user['role'], 'name' => $user['name']]]);
    case 'login':
        // password login (optional)
        $email = strtolower(sanitize_string($body['email'] ?? ''));
        $password = (string)($body['password'] ?? '');
        if (!$email || !$password) json_fail('Email and password required', 422);
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
        if (!$user || !verify_password($password, $user['password_hash'])) json_fail('Invalid credentials', 401);
        if ($user['status'] !== 'approved') json_fail('Account not approved', 403);

        $access = jwt_sign([
            'sub' => $user['id'],
            'email' => $user['email'],
            'role' => $user['role'],
            'exp' => time() + JWT_TTL_SECONDS,
        ], JWT_SECRET);
        $refreshToken = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO refresh_tokens(user_id, token, expires_at) VALUES (:uid, :tok, :exp)')->execute([
            'uid' => $user['id'],
            'tok' => $refreshToken,
            'exp' => (new DateTime("+" . JWT_REFRESH_TTL_SECONDS . " seconds"))->format('Y-m-d H:i:s'),
        ]);
        json_ok(['access_token' => $access, 'refresh_token' => $refreshToken, 'user' => ['id' => (int)$user['id'], 'role' => $user['role'], 'name' => $user['name']]]);
    case 'refresh':
        $token = (string)($body['refresh_token'] ?? '');
        if (!$token) json_fail('Refresh token required', 422);
        $stmt = $pdo->prepare('SELECT r.*, u.email, u.role FROM refresh_tokens r JOIN users u ON u.id = r.user_id WHERE r.token = :tok AND r.revoked = 0 AND r.expires_at > NOW() LIMIT 1');
        $stmt->execute(['tok' => $token]);
        $row = $stmt->fetch();
        if (!$row) json_fail('Invalid refresh token', 401);
        $access = jwt_sign([
            'sub' => $row['user_id'],
            'email' => $row['email'],
            'role' => $row['role'],
            'exp' => time() + JWT_TTL_SECONDS,
        ], JWT_SECRET);
        json_ok(['access_token' => $access]);
    case 'logout':
        $token = (string)($body['refresh_token'] ?? '');
        if ($token) {
            $pdo->prepare('UPDATE refresh_tokens SET revoked = 1 WHERE token = :tok')->execute(['tok' => $token]);
        }
        json_ok(['message' => 'Logged out']);
    default:
        json_fail('Unknown action', 404);
}
