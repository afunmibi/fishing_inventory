<?php
/**
 * FishCool Co. — Production-Hardened Application Bootstrap & Security Layer
 */

// 1. Lightweight .env loader (no external dependencies required)
$envFile = __DIR__ . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k !== '' && getenv($k) === false) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
    }
}

function env_val(string $key, string $default = ''): string {
    $val = getenv($key);
    return ($val !== false && $val !== '') ? (string)$val : $default;
}

define('APP_ENV', env_val('APP_ENV', 'development'));
define('IS_PROD', APP_ENV === 'production');
define('SESSION_LIFETIME', (int)env_val('SESSION_LIFETIME', '1800')); // 30 minutes idle timeout

define('DB_HOST', env_val('DB_HOST', '127.0.0.1'));
define('DB_USER', env_val('DB_USER', 'root'));
define('DB_PASS', env_val('DB_PASS', ''));
define('DB_NAME', env_val('DB_NAME', 'fishcool'));
define('DB_PORT', (int)env_val('DB_PORT', '3306'));

define('SITE_NAME', env_val('SITE_NAME', 'FishCool Co.'));
define('SITE_TAGLINE', env_val('SITE_TAGLINE', 'Cold-Chain Fish Sales & Inventory'));
define('CURRENCY', env_val('CURRENCY', '₦'));

// 2. Error handling, output buffering & global exception/fatal handler
$logDir = __DIR__ . '/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0750, true);
}
ini_set('log_errors', '1');
ini_set('error_log', $logDir . '/php_errors.log');
ini_set('display_errors', IS_PROD ? '0' : '1');
ini_set('display_startup_errors', IS_PROD ? '0' : '1');
error_reporting(E_ALL);

if (PHP_SAPI !== 'cli' && ob_get_level() === 0) {
    ob_start();
}

function render_friendly_error_page(string $refId, string $devDetails = ''): void {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "[FishCool Error {$refId}] {$devDetails}" . PHP_EOL);
        return;
    }
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    $safeRef = htmlspecialchars($refId, ENT_QUOTES, 'UTF-8');
    $safeSite = htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8');
    $devBlock = (!IS_PROD && $devDetails !== '')
        ? '<pre style="margin-top:16px;padding:12px;background:#0f172a;color:#f8fafc;border-radius:10px;text-align:left;overflow:auto;font-size:12px;">'
          . htmlspecialchars($devDetails, ENT_QUOTES, 'UTF-8') . '</pre>'
        : '';

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Something went wrong — ' . $safeSite . '</title>'
        . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f3f6fa;font-family:system-ui,-apple-system,sans-serif;color:#0f172a;padding:24px;}'
        . '.box{max-width:480px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:32px;text-align:center;box-shadow:0 12px 30px rgba(15,23,42,.08);}'
        . '.badge{display:inline-block;padding:4px 10px;border-radius:99px;background:#fee2e2;color:#991b1b;font-size:12px;font-weight:700;margin-bottom:12px;}'
        . 'h1{margin:0 0 8px;font-size:20px;}p{margin:0 0 20px;color:#64748b;font-size:14px;line-height:1.5;}'
        . '.btn{display:inline-block;padding:10px 18px;border-radius:9px;background:#0284c7;color:#fff;text-decoration:none;font-weight:600;font-size:14px;}</style></head>'
        . '<body><div class="box"><span class="badge">Reference: ' . $safeRef . '</span>'
        . '<h1>We hit an unexpected snag</h1>'
        . '<p>The error has been logged for the administrator. Your data was protected.</p>'
        . '<a class="btn" href="index.php">Return to Dashboard</a>' . $devBlock . '</div></body></html>';
}

set_exception_handler(function (Throwable $e): void {
    $ref = 'ERR-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $msg = sprintf('[%s] %s in %s:%d', $ref, $e->getMessage(), $e->getFile(), $e->getLine());
    error_log($msg . "\n" . $e->getTraceAsString());
    render_friendly_error_page($ref, $msg);
    exit(1);
});

register_shutdown_function(function (): void {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $ref = 'FAT-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $msg = sprintf('[%s] Fatal: %s in %s:%d', $ref, $err['message'], $err['file'], $err['line']);
        error_log($msg);
        render_friendly_error_page($ref, $msg);
    }
});

// 3. HTTP Security Headers (web requests only)
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? null) == 443)
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header(
        "Content-Security-Policy: default-src 'self'; " .
        "script-src 'self' 'unsafe-inline'; " .
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
        "font-src 'self' https://fonts.gstatic.com data:; " .
        "img-src 'self' data:; " .
        "object-src 'none'; base-uri 'self'; frame-ancestors 'none';"
    );
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// 4. Hardened Session Initialization
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_name('FISHCOOL_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// 5. Database Connection (mask internals in production)
mysqli_report(MYSQLI_REPORT_OFF);
$mysqli = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($mysqli->connect_error) {
    error_log('[FishCool DB] Connection failed: ' . $mysqli->connect_error);
    if (PHP_SAPI !== 'cli') {
        http_response_code(503);
        die(IS_PROD
            ? 'Service temporarily unavailable. Please contact the system administrator.'
            : 'Database connection failed: ' . htmlspecialchars($mysqli->connect_error, ENT_QUOTES, 'UTF-8')
        );
    }
    throw new RuntimeException('Database connection failed.');
}
$mysqli->set_charset('utf8mb4');

// 6. Auth, RBAC & Session Idle Timeout
function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

function isAdmin(): bool {
    return isLoggedIn() && (($_SESSION['role'] ?? '') === 'admin');
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }

    // Prevent browser caching of authenticated pages
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    // Enforce idle session timeout
    $now = time();
    if (isset($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity']) > SESSION_LIFETIME) {
        destroySessionCleanly();
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        flash('danger', 'Your session expired due to inactivity. Please sign in again.');
        header('Location: login.php');
        exit;
    }
    $_SESSION['last_activity'] = $now;
}

function requireAdmin(string $fallbackUrl = 'index.php'): void {
    requireLogin();
    if (!isAdmin()) {
        flash('danger', 'Administrator privileges are required for this action.');
        header('Location: ' . $fallbackUrl);
        exit;
    }
}

function destroySessionCleanly(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

// 7. Formatting & Validation Helpers
function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatMoney($amount): string {
    $num = (float)($amount ?? 0);
    $prefix = $num < 0 ? '-' : '';
    return $prefix . CURRENCY . number_format(abs($num), 2);
}

function formatQty($quantity, $unit = ''): string {
    $formatted = rtrim(rtrim(number_format((float)$quantity, 2, '.', ','), '0'), '.');
    return $unit !== '' ? $formatted . ' ' . $unit : $formatted;
}

function formatDate($date): string {
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime((string)$date);
    return $ts ? date('M d, Y', $ts) : '—';
}

function valid_date(?string $input, string $fallback = ''): string {
    if ($input === null || trim($input) === '') {
        return $fallback;
    }
    $d = DateTime::createFromFormat('Y-m-d', trim($input));
    return ($d && $d->format('Y-m-d') === trim($input)) ? trim($input) : $fallback;
}

/**
 * Neutralize Excel/CSV formula injection (CWE-1236)
 */
function csv_safe($value): string {
    $str = (string)($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

function flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

// 8. CSRF Protection with Safe Same-Origin Fallback
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function safe_local_redirect(string $fallback = 'index.php'): string {
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref !== '') {
        $parsed = parse_url($ref);
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (empty($parsed['host']) || strcasecmp($parsed['host'], $host) === 0) {
            $path = basename($parsed['path'] ?? '');
            if ($path !== '' && preg_match('/^[a-z0-9_\-]+\.php$/i', $path)) {
                return $path;
            }
        }
    }
    return $fallback;
}

function verify_csrf(string $fallback = 'index.php'): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            flash('danger', 'Security token expired or invalid. Please submit the form again.');
            header('Location: ' . safe_local_redirect($fallback));
            exit;
        }
    }
}

function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $letters .= strtoupper(substr($part, 0, 1));
        }
    }
    return $letters ?: 'FC';
}
