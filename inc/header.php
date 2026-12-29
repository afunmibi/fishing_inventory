<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= SITE_NAME ?> - <?= $page_title ?? 'Dashboard' ?></title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php if (isLoggedIn()): ?>
<div class="d-flex" id="wrapper">
    <div class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <a href="index.php"><?= SITE_NAME ?></a>
            <small>Inventory System</small>
        </div>
        <div class="sidebar-overlay d-lg-none" onclick="document.getElementById('sidebar').classList.remove('show')"></div>
        <button class="sidebar-close d-lg-none" onclick="document.getElementById('sidebar').classList.remove('show')">&times;</button>
        <nav class="sidebar-nav">
            <ul>
                <li><a href="index.php" class="<?= basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : '' ?>">Dashboard</a></li>
            </ul>
            <div class="sidebar-label">Finance</div>
            <ul>
                <li><a href="ledger.php" class="<?= basename($_SERVER['PHP_SELF']) == 'ledger.php' ? 'active' : '' ?>">Ledger</a></li>
                <li><a href="transaction.php" class="<?= basename($_SERVER['PHP_SELF']) == 'transaction.php' ? 'active' : '' ?>">Sales</a></li>
            </ul>
            <div class="sidebar-label">Inventory</div>
            <ul>
                <li><a href="categories.php" class="<?= basename($_SERVER['PHP_SELF']) == 'categories.php' ? 'active' : '' ?>">Categories</a></li>
                <li><a href="products.php" class="<?= basename($_SERVER['PHP_SELF']) == 'products.php' ? 'active' : '' ?>">Products</a></li>
                <li><a href="stock.php" class="<?= basename($_SERVER['PHP_SELF']) == 'stock.php' ? 'active' : '' ?>">Stock Movements</a></li>
            </ul>
            <div class="sidebar-label">People</div>
            <ul>
                <li><a href="customers.php" class="<?= basename($_SERVER['PHP_SELF']) == 'customers.php' ? 'active' : '' ?>">Customers</a></li>
                <li><a href="suppliers.php" class="<?= basename($_SERVER['PHP_SELF']) == 'suppliers.php' ? 'active' : '' ?>">Suppliers</a></li>
            </ul>
        </nav>
        <div class="sidebar-footer">
            <div class="d-flex align-items-center justify-content-between">
                <span><?= htmlspecialchars($_SESSION['full_name']) ?></span>
                <a href="logout.php" class="btn btn-sm btn-outline-light">Logout</a>
            </div>
        </div>
    </div>
    <div id="page-content-wrapper">
        <nav class="mobile-topbar d-lg-none">
            <button onclick="document.getElementById('sidebar').classList.toggle('show')">&#9776;</button>
            <span><?= SITE_NAME ?></span>
            <a href="logout.php">Logout</a>
        </nav>
        <div class="container-fluid p-3">
            <?php if (isset($_SESSION['flash'])): ?>
                <div class="alert alert-<?= $_SESSION['flash']['type'] ?> alert-dismissible fade show"><?= $_SESSION['flash']['message'] ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
                <?php unset($_SESSION['flash']); ?>
            <?php endif; ?>
<?php else: ?>
<div class="container">
<?php endif; ?>
