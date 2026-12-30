<?php
/**
 * FishCool Co. — CLI Deployment Preflight Checker
 * Usage: php deploy-check.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

$passed = 0;
$warnings = 0;
$failed = 0;

function out_pass(string $msg): void {
    global $passed;
    $passed++;
    echo "  [PASS] {$msg}\n";
}

function out_warn(string $msg): void {
    global $warnings;
    $warnings++;
    echo "  [WARN] {$msg}\n";
}

function out_fail(string $msg): void {
    global $failed;
    $failed++;
    echo "  [FAIL] {$msg}\n";
}

echo "\n=== FishCool Co. Production Deployment Preflight ===\n\n";

// 1. PHP Version
if (version_compare(PHP_VERSION, '8.0.0', '>=')) {
    out_pass('PHP version: ' . PHP_VERSION . ' (>= 8.0 required)');
} else {
    out_fail('PHP version ' . PHP_VERSION . ' is below 8.0.0');
}

// 2. Required Extensions
foreach (['mysqli', 'json', 'session', 'openssl'] as $ext) {
    if (extension_loaded($ext)) {
        out_pass("PHP extension loaded: {$ext}");
    } else {
        out_fail("Missing required PHP extension: {$ext}");
    }
}

// 3. .env File Check
$envPath = __DIR__ . '/.env';
if (is_file($envPath)) {
    out_pass('.env file exists');
} else {
    out_warn('.env file not found (running with local Laragon defaults — copy .env.example to .env for production)');
}

// 4. Bootstrap config & check APP_ENV
try {
    require_once __DIR__ . '/config.php';
    out_pass('config.php loaded & database connected (' . $mysqli->server_info . ')');
    if (IS_PROD) {
        out_pass('APP_ENV is set to production (display_errors=0)');
    } else {
        out_warn('APP_ENV is "' . APP_ENV . '" — set APP_ENV=production before public launch');
    }
} catch (Throwable $e) {
    out_fail('Bootstrap/DB failed: ' . $e->getMessage());
    exit(1);
}

// 5. Logs Directory Writability
$logDir = __DIR__ . '/logs';
$probeFile = $logDir . '/.write_test_' . getmypid();
if (is_dir($logDir) && @file_put_contents($probeFile, 'ok') !== false) {
    @unlink($probeFile);
    out_pass('logs/ directory is writable');
} else {
    out_fail('logs/ directory is not writable by PHP (run chmod 775 logs)');
}

// 6. Required Database Tables
$requiredTables = ['users', 'categories', 'products', 'customers', 'suppliers', 'stock_transactions', 'financial_transactions'];
$existingTables = [];
$res = $mysqli->query('SHOW TABLES');
if ($res) {
    while ($row = $res->fetch_row()) {
        $existingTables[] = $row[0];
    }
}
foreach ($requiredTables as $tbl) {
    if (in_array($tbl, $existingTables, true)) {
        out_pass("Table exists: {$tbl}");
    } else {
        out_fail("Missing database table: {$tbl} (import sql/schema.sql)");
    }
}

// 7. Strict MySQL ONLY_FULL_GROUP_BY Compatibility Test
$mysqli->query("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
try {
    require_once __DIR__ . '/models/Product.php';
    require_once __DIR__ . '/models/FinanceTransaction.php';
    require_once __DIR__ . '/models/StockTransaction.php';
    require_once __DIR__ . '/models/Report.php';

    $p = new Product();
    $f = new FinanceTransaction();
    $s = new StockTransaction();
    $r = new Report();

    $from = date('Y-m-d', strtotime('-29 days'));
    $to = date('Y-m-d');

    $p->getInventoryStats();
    $f->getTotals();
    $f->getDailySummary(7);
    $s->getTopSellingProducts(5);
    $r->getFinancialSummary($from, $to);
    $r->getProductProfitability($from, $to);
    $r->getCategoryBreakdown($from, $to);
    $r->getInventoryHealth(30);
    $r->getTopCustomers($from, $to);
    $r->getTopSuppliers($from, $to);

    out_pass('All core & report queries passed under strict ONLY_FULL_GROUP_BY mode');
} catch (Throwable $e) {
    out_fail('Strict SQL query failed: ' . $e->getMessage());
}

// 8. Default Password Security Check
$adminRes = $mysqli->query("SELECT username, password FROM users WHERE username IN ('admin', 'staff')");
$weakUsers = [];
if ($adminRes) {
    while ($u = $adminRes->fetch_assoc()) {
        if (password_verify('password', $u['password'])) {
            $weakUsers[] = $u['username'];
        }
    }
}
if (empty($weakUsers)) {
    out_pass('No default "password" credentials detected on admin/staff accounts');
} else {
    out_warn('Default password still active for: ' . implode(', ', $weakUsers) . ' — change before production launch');
}

// 9. Linux Case-Sensitivity Require Audit
$caseErrors = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__));
foreach ($it as $file) {
    if ($file->getExtension() !== 'php') continue;
    $content = file_get_contents($file->getPathname());
    if (preg_match_all("/(?:require|require_once|include|include_once)\s*(?:\(\s*)?(?:__DIR__\s*\.\s*)?['\"]([^'\"]+\.php)['\"]/", $content, $matches)) {
        foreach ($matches[1] as $relPath) {
            $base = str_starts_with($relPath, '/') ? $file->getPath() : __DIR__;
            $target = realpath($base . '/' . ltrim($relPath, '/'));
            if (!$target || !is_file($target)) {
                $caseErrors[] = basename($file->getPathname()) . " -> {$relPath} (missing)";
                continue;
            }
            // Verify exact filename casing on disk
            $expectedBase = basename($relPath);
            $actualBase = basename($target);
            if ($expectedBase !== $actualBase) {
                $caseErrors[] = basename($file->getPathname()) . " -> {$relPath} (actual: {$actualBase})";
            }
        }
    }
}
if (empty($caseErrors)) {
    out_pass('All PHP require/include paths match exact filename casing (Linux-safe)');
} else {
    foreach ($caseErrors as $ce) {
        out_fail("Case/path mismatch: {$ce}");
    }
}

echo "\n---------------------------------------------------\n";
echo "Summary: {$passed} passed, {$warnings} warning(s), {$failed} failed.\n";
echo "---------------------------------------------------\n\n";

exit($failed > 0 ? 1 : 0);
