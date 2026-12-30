<?php
require_once 'config.php';
require_once 'inc/icons.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

// Lightweight file-backed brute-force rate limiter (5 attempts / 15 minutes)
function get_rate_limit_file(): string {
    return __DIR__ . '/logs/login_attempts.json';
}

function read_rate_limits(): array {
    $file = get_rate_limit_file();
    if (!is_file($file)) return [];
    $raw = @file_get_contents($file);
    $data = $raw ? json_decode($raw, true) : [];
    return is_array($data) ? $data : [];
}

function write_rate_limits(array $data): void {
    $file = get_rate_limit_file();
    $fp = @fopen($file, 'c+');
    if ($fp && flock($fp, LOCK_EX)) {
        ftruncate($fp, 0);
        fwrite($fp, json_encode($data));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function check_login_throttle(string $key, int $maxAttempts = 5, int $windowSec = 900): int {
    $data = read_rate_limits();
    $now = time();
    $attempts = array_values(array_filter($data[$key] ?? [], fn($ts) => ($now - (int)$ts) < $windowSec));
    if (count($attempts) >= $maxAttempts) {
        $oldest = (int)$attempts[0];
        return max(1, (int)ceil(($windowSec - ($now - $oldest)) / 60));
    }
    return 0;
}

function record_failed_login(string $key, int $windowSec = 900): void {
    $data = read_rate_limits();
    $now = time();
    // Prune stale entries across keys
    foreach ($data as $k => $list) {
        $filtered = array_values(array_filter((array)$list, fn($ts) => ($now - (int)$ts) < $windowSec));
        if (empty($filtered)) unset($data[$k]);
        else $data[$k] = $filtered;
    }
    $data[$key][] = $now;
    write_rate_limits($data);
}

function clear_failed_logins(string $key): void {
    $data = read_rate_limits();
    if (isset($data[$key])) {
        unset($data[$key]);
        write_rate_limits($data);
    }
}

// Dummy bcrypt hash to equalize timing when username does not exist
const DUMMY_HASH = '$2y$10$enP5m2lSaBPxxszie7taoe0E7hgNBcgRSuS7s24ZJyxP/7KRrvaNW';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('login.php');

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $throttleKey = hash('sha256', $ip . '|' . strtolower($username));

    $waitMinutes = check_login_throttle($throttleKey);
    if ($waitMinutes > 0) {
        $error = "Too many failed login attempts. Please try again in {$waitMinutes} minute(s).";
    } else {
        $stmt = $mysqli->prepare("SELECT id, username, password, full_name, role FROM users WHERE username = ? LIMIT 1");
        if (!$stmt) {
            error_log('[FishCool Login] Prepare failed: ' . $mysqli->error);
            $error = 'Unable to authenticate right now. Please try again.';
        } else {
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();

            $hashToCheck = $user ? $user['password'] : DUMMY_HASH;
            $validPassword = password_verify($password, $hashToCheck);

            if (!$user || !$validPassword) {
                record_failed_login($throttleKey);
                $error = 'Invalid username or password. Please check your credentials.';
            } else {
                clear_failed_logins($throttleKey);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['last_activity'] = time();
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                flash('success', 'Welcome back, ' . $user['full_name'] . '!');
                header('Location: index.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — <?= e(SITE_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="login-shell">
    <section class="login-visual">
        <div class="d-flex align-items-center gap-3">
            <span class="brand-mark" style="width:46px;height:46px;border-radius:13px;">
                <?= icon('fish', 26) ?>
            </span>
            <div>
                <div class="fw-bold fs-5 lh-sm"><?= e(SITE_NAME) ?></div>
                <small style="color:#7dd3fc;"><?= e(SITE_TAGLINE) ?></small>
            </div>
        </div>

        <div class="login-visual-content">
            <span class="fc-badge" style="background:rgba(56,189,248,0.18);color:#7dd3fc;border:1px solid rgba(56,189,248,0.28);">
                <?= icon('snowflake', 13) ?> Real-Time Seafood Operations
            </span>
            <h1>Precision control from cold room to counter.</h1>
            <p>
                Manage fresh, frozen, and smoked fish stock by weight, run lightning-fast POS checkout,
                print customer receipts, and track supplier &amp; customer credit balances in one unified ledger.
            </p>

            <div class="login-features">
                <div class="login-feature-card">
                    <strong>Visual Fish POS</strong>
                    <span>Tap-to-add varieties with decimal kg weight controls.</span>
                </div>
                <div class="login-feature-card">
                    <strong>Live Stock Valuation</strong>
                    <span>Monitor cost basis, margins, and reorder alerts.</span>
                </div>
                <div class="login-feature-card">
                    <strong>Smart Credit Ledger</strong>
                    <span>Track paid vs unpaid invoices and party balances.</span>
                </div>
                <div class="login-feature-card">
                    <strong>Executive Analytics</strong>
                    <span>Real-time P&amp;L, fish margins, and stock runway.</span>
                </div>
            </div>
        </div>

        <div class="small" style="color:#94a3b8;">
            &copy; <?= date('Y') ?> <?= e(SITE_NAME) ?> &bull; Cold-Chain Management Suite
        </div>
    </section>

    <section class="login-form-pane">
        <div class="login-card">
            <div class="d-flex d-lg-none align-items-center gap-2 mb-3">
                <span class="brand-mark" style="width:36px;height:36px;"><?= icon('fish', 20) ?></span>
                <strong class="fs-5"><?= e(SITE_NAME) ?></strong>
            </div>

            <h2>Sign in to workspace</h2>
            <p class="text-muted small mb-4">Enter your staff or administrator credentials to continue.</p>

            <?php if (isset($_SESSION['flash'])): ?>
                <div class="alert alert-<?= $_SESSION['flash']['type'] === 'success' ? 'success' : 'danger' ?> fc-alert py-2 px-3 small">
                    <?= icon($_SESSION['flash']['type'] === 'success' ? 'check' : 'alert', 16) ?>
                    <span><?= e($_SESSION['flash']['message']) ?></span>
                </div>
                <?php unset($_SESSION['flash']); ?>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger fc-alert py-2 px-3 small">
                    <?= icon('alert', 16) ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" autocomplete="on">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input
                        id="username"
                        type="text"
                        name="username"
                        class="form-control"
                        placeholder="Enter username"
                        value="<?= e($_POST['username'] ?? '') ?>"
                        required
                        autofocus
                    >
                </div>
                <div class="mb-4">
                    <label for="password" class="form-label">Password</label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        class="form-control"
                        placeholder="Enter your password"
                        required
                    >
                </div>
                <button type="submit" class="btn btn-primary w-100 py-2">
                    <?= icon('shield', 16) ?>
                    <span>Sign In</span>
                </button>
            </form>

            <?php if (!IS_PROD): ?>
                <div class="demo-creds-box">
                    <div class="fw-semibold text-dark mb-1">Development Default Access</div>
                    <div>Admin: <code>admin</code> / <code>password</code></div>
                    <div>Staff: <code>staff</code> / <code>password</code></div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>
</body>
</html>
