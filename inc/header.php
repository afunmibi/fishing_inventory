<?php
require_once __DIR__ . '/icons.php';

$current_page = basename($_SERVER['PHP_SELF']);
$nav_low_stock = 0;
$nav_unpaid = 0;

if (isLoggedIn() && isset($mysqli)) {
    $lsRes = $mysqli->query("SELECT COUNT(*) AS c FROM products WHERE (stock_quantity <= reorder_level AND reorder_level > 0) OR stock_quantity <= 0");
    if ($lsRes) {
        $nav_low_stock = (int)($lsRes->fetch_assoc()['c'] ?? 0);
    }
    $upRes = $mysqli->query("SELECT COUNT(*) AS c FROM financial_transactions WHERE payment_status = 'unpaid'");
    if ($upRes) {
        $nav_unpaid = (int)($upRes->fetch_assoc()['c'] ?? 0);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title ?? 'Dashboard') ?> — <?= e(SITE_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php if (isLoggedIn()): ?>
<div id="wrapper">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-overlay d-xl-none" onclick="toggleSidebar(false)"></div>
        <button class="sidebar-close d-xl-none" type="button" onclick="toggleSidebar(false)" aria-label="Close menu">&times;</button>

        <div class="sidebar-brand">
            <span class="brand-mark"><?= icon('fish', 22) ?></span>
            <div class="brand-text">
                <a href="index.php"><?= e(SITE_NAME) ?></a>
                <small><span class="brand-dot"></span> Cold-Chain Live</small>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="sidebar-label">Overview</div>
            <ul>
                <li>
                    <a href="index.php" class="<?= $current_page === 'index.php' ? 'active' : '' ?>">
                        <?= icon('dashboard', 17) ?>
                        <span>Dashboard</span>
                    </a>
                </li>
            </ul>

            <div class="sidebar-label">Sales &amp; Finance</div>
            <ul>
                <li>
                    <a href="transaction.php" class="<?= $current_page === 'transaction.php' ? 'active' : '' ?>">
                        <?= icon('pos', 17) ?>
                        <span>Fish Sales POS</span>
                    </a>
                </li>
                <li>
                    <a href="ledger.php" class="<?= $current_page === 'ledger.php' ? 'active' : '' ?>">
                        <?= icon('ledger', 17) ?>
                        <span>Financial Ledger</span>
                        <?php if ($nav_unpaid > 0): ?>
                            <span class="nav-pill-count amber" title="Unpaid entries"><?= $nav_unpaid ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <a href="reports.php" class="<?= $current_page === 'reports.php' ? 'active' : '' ?>">
                        <?= icon('chart', 17) ?>
                        <span>Reports</span>
                    </a>
                </li>
            </ul>

            <div class="sidebar-label">Cold Storage</div>
            <ul>
                <li>
                    <a href="products.php" class="<?= $current_page === 'products.php' ? 'active' : '' ?>">
                        <?= icon('box', 17) ?>
                        <span>Fish Inventory</span>
                        <?php if ($nav_low_stock > 0): ?>
                            <span class="nav-pill-count" title="Low stock alerts"><?= $nav_low_stock ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <a href="stock.php" class="<?= $current_page === 'stock.php' ? 'active' : '' ?>">
                        <?= icon('arrows', 17) ?>
                        <span>Stock Movements</span>
                    </a>
                </li>
                <li>
                    <a href="categories.php" class="<?= $current_page === 'categories.php' ? 'active' : '' ?>">
                        <?= icon('tag', 17) ?>
                        <span>Categories</span>
                    </a>
                </li>
            </ul>

            <div class="sidebar-label">Partners</div>
            <ul>
                <li>
                    <a href="customers.php" class="<?= $current_page === 'customers.php' ? 'active' : '' ?>">
                        <?= icon('users', 17) ?>
                        <span>Customers</span>
                    </a>
                </li>
                <li>
                    <a href="suppliers.php" class="<?= $current_page === 'suppliers.php' ? 'active' : '' ?>">
                        <?= icon('truck', 17) ?>
                        <span>Suppliers</span>
                    </a>
                </li>
            </ul>
        </nav>

        <div class="sidebar-footer">
            <div class="user-chip">
                <div class="user-avatar"><?= e(initials($_SESSION['full_name'] ?? 'Admin')) ?></div>
                <div class="user-meta">
                    <strong><?= e($_SESSION['full_name'] ?? 'User') ?></strong>
                    <span><?= e($_SESSION['role'] ?? 'staff') ?> account</span>
                </div>
                <form method="post" action="logout.php" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-logout-icon border-0" title="Sign out" aria-label="Sign out">
                        <?= icon('logout', 16) ?>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <div id="page-content-wrapper">
        <header class="app-topbar no-print">
            <div class="topbar-left">
                <button class="menu-toggle-btn" type="button" onclick="toggleSidebar()" aria-label="Toggle navigation">
                    <?= icon('menu', 19) ?>
                </button>
                <div class="topbar-title">
                    <h1><?= e($page_title ?? 'Dashboard') ?></h1>
                    <?php if (!empty($page_subtitle)): ?>
                        <small><?= e($page_subtitle) ?></small>
                    <?php endif; ?>
                </div>
            </div>
            <div class="topbar-right">
                <span class="topbar-date-pill">
                    <?= icon('clock', 14) ?>
                    <?= date('D, M d Y') ?>
                </span>
                <?php if ($current_page !== 'transaction.php'): ?>
                    <a href="transaction.php" class="btn btn-primary btn-sm px-3">
                        <?= icon('plus', 15) ?>
                        <span>New Sale</span>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <main class="main-content">
            <?php if (isset($_SESSION['flash'])): ?>
                <?php
                    $fType = $_SESSION['flash']['type'] === 'success' ? 'success' : 'danger';
                    $fIcon = $fType === 'success' ? 'check' : 'alert';
                ?>
                <div class="alert alert-<?= $fType ?> fc-alert alert-dismissible fade show" role="alert">
                    <?= icon($fIcon, 18) ?>
                    <span class="flex-grow-1"><?= e($_SESSION['flash']['message']) ?></span>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php unset($_SESSION['flash']); ?>
            <?php endif; ?>
<?php else: ?>
<div>
<?php endif; ?>
