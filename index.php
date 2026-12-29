<?php
require_once 'config.php';
requireLogin();

require_once 'models/Product.php';
require_once 'models/Category.php';
require_once 'models/Customer.php';
require_once 'models/Supplier.php';
require_once 'models/FinanceTransaction.php';
require_once 'models/StockTransaction.php';

$prod = new Product();
$cat = new Category();
$cust = new Customer();
$supp = new Supplier();
$fin = new FinanceTransaction();
$stockT = new StockTransaction();

$totalProducts = count($prod->getAll());
$totalCategories = count($cat->getAll());
$totalCustomers = count($cust->getAll());
$totalSuppliers = count($supp->getAll());
$finTotals = $fin->getTotals();
$lowStock = $prod->getLowStock();
$recentStock = $stockT->getRecent(10);
$recentFinance = $fin->getRecent(10);

$page_title = 'Dashboard';
require_once 'inc/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card text-bg-primary shadow-sm">
            <div class="card-body">
                <h6 class="card-title">Products</h6>
                <h2 class="mb-0"><?= $totalProducts ?></h2>
                <small><?= $totalCategories ?> categories</small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-bg-success shadow-sm">
            <div class="card-body">
                <h6 class="card-title">Total Credit (Sales)</h6>
                <h2 class="mb-0"><?= formatMoney($finTotals['total_credit']) ?></h2>
                <small>Money received/receivable</small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-bg-warning shadow-sm">
            <div class="card-body">
                <h6 class="card-title">Total Debit (Purchases)</h6>
                <h2 class="mb-0"><?= formatMoney($finTotals['total_debit']) ?></h2>
                <small>Money spent/owing</small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-bg-info shadow-sm">
            <div class="card-body">
                <h6 class="card-title">Net Balance</h6>
                <h2 class="mb-0"><?= formatMoney($finTotals['balance']) ?></h2>
                <small><?= $totalCustomers ?> customers, <?= $totalSuppliers ?> suppliers</small>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Low Stock Alert</span>
                <a href="products.php" class="btn btn-sm btn-outline-primary">Manage</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Product</th><th>Stock</th><th>Reorder</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php if (empty($lowStock)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">All products well-stocked</td></tr>
                            <?php else: foreach ($lowStock as $p): ?>
                                <tr>
                                    <td><?= htmlspecialchars($p['name']) ?></td>
                                    <td><?= $p['stock_quantity'] ?> <?= $p['unit'] ?></td>
                                    <td><?= $p['reorder_level'] ?> <?= $p['unit'] ?></td>
                                    <td><span class="badge bg-danger">Low</span></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Recent Stock Movements</span>
                <a href="stock.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Product</th><th>Type</th><th>Qty</th><th>Date</th></tr></thead>
                        <tbody>
                            <?php foreach ($recentStock as $s): ?>
                                <tr>
                                    <td><?= htmlspecialchars($s['product_name']) ?></td>
                                    <td><span class="badge bg-<?= $s['type'] == 'in' ? 'success' : 'danger' ?>"><?= strtoupper($s['type']) ?></span></td>
                                    <td><?= $s['quantity'] ?></td>
                                    <td><?= formatDate($s['transaction_date']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mt-2">
    <div class="col-md-12">
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Recent Financial Transactions</span>
                <a href="ledger.php" class="btn btn-sm btn-outline-primary">View Ledger</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Date</th><th>Type</th><th>Category</th><th>Amount</th><th>Description</th></tr></thead>
                        <tbody>
                            <?php foreach ($recentFinance as $f): ?>
                                <tr>
                                    <td><?= formatDate($f['transaction_date']) ?></td>
                                    <td><span class="badge bg-<?= $f['type'] == 'credit' ? 'success' : 'warning' ?>"><?= ucfirst($f['type']) ?></span></td>
                                    <td><?= ucfirst(str_replace('_', ' ', $f['category'])) ?></td>
                                    <td><?= formatMoney($f['amount']) ?></td>
                                    <td><?= htmlspecialchars($f['description']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once 'inc/footer.php'; ?>
