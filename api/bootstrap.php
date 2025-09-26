<?php
declare(strict_types=1);

// Common bootstrap for MitiHub API
// - JSON response helpers
// - CORS handling
// - Error handling
// - JWT + DB bootstrap

// Basic CORS (adjust origin as needed)
$origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
header('Access-Control-Allow-Origin: ' . $origin);
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Default timezone
@date_default_timezone_set('Africa/Nairobi');

// Error -> JSON
set_exception_handler(function (Throwable $e) {
    $code = $e->getCode();
    if (!is_int($code) || $code < 400 || $code > 599) {
        $code = 500;
    }
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'error' => [
            'message' => $e->getMessage(),
            'type' => (new ReflectionClass($e))->getShortName(),
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
});

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false; // respect @ suppression
    }
    throw new ErrorException($message, 500, $severity, $file, $line);
});

function json_ok($data = null, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function json_fail(string $message, int $status = 400, $extra = null): void
{
    http_response_code($status);
    echo json_encode([
        'success' => false,
        'error' => ['message' => $message, 'extra' => $extra],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
        json_fail('Invalid JSON body', 400);
    }
    return $data ?? [];
}

function require_method(array $allowed): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'], $allowed, true)) {
        json_fail('Method Not Allowed', 405);
    }
}

// Secrets (set a strong secret in production via env or config file)
if (!defined('JWT_SECRET')) {
    define('JWT_SECRET', getenv('MITIHUB_JWT_SECRET') ?: 'CHANGE_ME_PLEASE_GENERATE_STRONG_SECRET');
}
if (!defined('JWT_TTL_SECONDS')) {
    // 15 minutes access token
    define('JWT_TTL_SECONDS', 15 * 60);
}
if (!defined('JWT_REFRESH_TTL_SECONDS')) {
    // 30 days refresh token
    define('JWT_REFRESH_TTL_SECONDS', 30 * 24 * 60 * 60);
}

// Include shared libs
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/jwt.php';

// Authorization helpers
function get_authorization_header(): ?string
{
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        return trim($_SERVER['HTTP_AUTHORIZATION']);
    }
    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        if (isset($headers['Authorization'])) {
            return trim($headers['Authorization']);
        }
    }
    return null;
}

function require_auth(?array $roles = null): array
{
    $hdr = get_authorization_header();
    if (!$hdr || stripos($hdr, 'Bearer ') !== 0) {
        json_fail('Missing Bearer token', 401);
    }
    $token = trim(substr($hdr, 7));
    try {
        $payload = jwt_verify($token, JWT_SECRET);
    } catch (Throwable $e) {
        json_fail('Invalid or expired token', 401);
    }

    // Optional role check
    if ($roles && isset($payload['role'])) {
        if (!in_array($payload['role'], $roles, true)) {
            json_fail('Forbidden', 403);
        }
    }

    return $payload; // contains id, email, role, exp
}

function require_admin(): array
{
    return require_auth(['admin','super_admin']);
}

function require_super_admin(): array
{
    return require_auth(['super_admin']);
}

function sanitize_string(?string $v): string
{
    $v = trim((string)($v ?? ''));
    $v = strip_tags($v);
    return $v;
}
