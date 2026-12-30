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

$invStats = $prod->getInventoryStats();
$totalCategories = count($cat->getAll());
$totalCustomers = count($cust->getAll());
$totalSuppliers = count($supp->getAll());
$finTotals = $fin->getTotals();
$lowStock = $prod->getLowStock();
$recentStock = $stockT->getRecent(6);
$recentFinance = $fin->getRecent(7);
$dailySeries = $fin->getDailySummary(7);
$topFish = $stockT->getTopSellingProducts(5);

$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

$page_title = 'Dashboard';
$page_subtitle = 'Real-time cold storage, sales velocity, and cashflow';
require_once 'inc/header.php';
?>

<section class="dash-hero">
    <div>
        <h2><?= $greeting ?>, <?= e(explode(' ', $_SESSION['full_name'])[0]) ?>.</h2>
        <p>
            Today's sales total <strong><?= formatMoney($finTotals['today_sales']) ?></strong> &bull;
            <?= $invStats['low_stock_count'] > 0
                ? '<strong>' . $invStats['low_stock_count'] . ' fish ' . ($invStats['low_stock_count'] === 1 ? 'variety needs' : 'varieties need') . ' restocking</strong>'
                : 'All cold-room stock levels are healthy' ?>
            <?php if ($finTotals['unpaid_count'] > 0): ?>
                &bull; <strong><?= $finTotals['unpaid_count'] ?> unpaid</strong> ledger <?= $finTotals['unpaid_count'] === 1 ? 'entry' : 'entries' ?>
            <?php endif; ?>
        </p>
    </div>
    <div class="dash-hero-actions">
        <a href="transaction.php" class="btn btn-primary">
            <?= icon('pos', 16) ?>
            <span>Open Fish POS</span>
        </a>
        <a href="stock.php" class="btn btn-hero-light">
            <?= icon('arrows', 16) ?>
            <span>Receive Stock</span>
        </a>
        <a href="ledger.php" class="btn btn-hero-light">
            <?= icon('ledger', 16) ?>
            <span>View Ledger</span>
        </a>
    </div>
</section>

<!-- KPI Grid -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#0284c7;--kpi-icon-bg:#e0f2fe;">
            <div class="kpi-top">
                <span class="kpi-label">Total Sales &amp; Inflows</span>
                <span class="kpi-icon"><?= icon('trend-up', 20) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($finTotals['total_credit']) ?></div>
            <div class="kpi-meta">
                <?php if ($finTotals['unpaid_receivables'] > 0): ?>
                    <span class="fc-badge fc-badge-warning"><?= formatMoney($finTotals['unpaid_receivables']) ?> unpaid</span>
                <?php else: ?>
                    <span class="fc-badge fc-badge-success">All invoices settled</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#10b981;--kpi-icon-bg:#d1fae5;">
            <div class="kpi-top">
                <span class="kpi-label">Inventory Retail Value</span>
                <span class="kpi-icon"><?= icon('layers', 20) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($invStats['retail_value']) ?></div>
            <div class="kpi-meta">
                <span>Cost: <strong class="text-dark num"><?= formatMoney($invStats['cost_value']) ?></strong></span>
                <span class="fc-badge fc-badge-success"><?= number_format($invStats['margin_pct'], 1) ?>% margin</span>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#f59e0b;--kpi-icon-bg:#fef3c7;">
            <div class="kpi-top">
                <span class="kpi-label">Cold-Room Stock</span>
                <span class="kpi-icon"><?= icon('snowflake', 20) ?></span>
            </div>
            <div class="kpi-value"><?= formatQty($invStats['total_units']) ?> <small class="fs-6 fw-semibold text-muted">units</small></div>
            <div class="kpi-meta">
                <span><?= $invStats['total_products'] ?> varieties in <?= $totalCategories ?> categories</span>
                <?php if ($invStats['low_stock_count'] > 0): ?>
                    <span class="fc-badge fc-badge-danger"><?= $invStats['low_stock_count'] ?> low</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:<?= $finTotals['balance'] >= 0 ? '#6366f1' : '#ef4444' ?>;--kpi-icon-bg:<?= $finTotals['balance'] >= 0 ? '#e0e7ff' : '#fee2e2' ?>;">
            <div class="kpi-top">
                <span class="kpi-label">Net Cashflow Balance</span>
                <span class="kpi-icon"><?= icon('wallet', 20) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($finTotals['balance']) ?></div>
            <div class="kpi-meta">
                <span><?= $totalCustomers ?> customers &bull; <?= $totalSuppliers ?> suppliers</span>
            </div>
        </div>
    </div>
</div>

<!-- Chart + Top Moving Fish -->
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="fc-card h-100">
            <div class="fc-card-header">
                <div>
                    <h2 class="fc-card-title">7-Day Cashflow Pulse</h2>
                    <p class="fc-card-subtitle">Daily fish sales inflows compared against stock purchases &amp; expenses</p>
                </div>
                <div class="chart-legend">
                    <span><i class="legend-dot" style="background:#0ea5e9;"></i>Sales / Credits</span>
                    <span><i class="legend-dot" style="background:#f59e0b;"></i>Purchases / Debits</span>
                </div>
            </div>
            <div class="fc-card-body">
                <div class="chart-wrap">
                    <canvas id="cashflowChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="fc-card h-100">
            <div class="fc-card-header">
                <div>
                    <h2 class="fc-card-title">Top Moving Fish</h2>
                    <p class="fc-card-subtitle">Best-selling varieties by revenue</p>
                </div>
                <a href="products.php" class="btn btn-outline-secondary btn-sm">Catalog</a>
            </div>
            <div class="fc-card-body">
                <?php if (empty($topFish)): ?>
                    <div class="empty-state py-4">
                        <div class="empty-state-icon"><?= icon('fish', 24) ?></div>
                        <div class="fw-semibold text-dark mb-1">No sales recorded yet</div>
                        <p class="small mb-3">Complete your first sale on the Fish POS to see top movers here.</p>
                        <a href="transaction.php" class="btn btn-primary btn-sm">Launch POS</a>
                    </div>
                <?php else: ?>
                    <?php $maxRev = max(1, (float)$topFish[0]['revenue']); ?>
                    <?php foreach ($topFish as $tf): ?>
                        <?php $pct = min(100, round(((float)$tf['revenue'] / $maxRev) * 100)); ?>
                        <div class="top-fish-item">
                            <div class="d-flex justify-content-between align-items-baseline gap-2">
                                <div>
                                    <div class="fw-semibold text-dark"><?= e($tf['name']) ?></div>
                                    <small class="text-muted"><?= formatQty($tf['qty_sold'], $tf['unit']) ?> sold</small>
                                </div>
                                <strong class="num text-dark"><?= formatMoney($tf['revenue']) ?></strong>
                            </div>
                            <div class="top-fish-bar">
                                <span style="width: <?= $pct ?>%;"></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Low Stock Alerts + Recent Stock Movements -->
<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="fc-card h-100">
            <div class="fc-card-header">
                <div>
                    <h2 class="fc-card-title">
                        <?= icon('alert', 16, 'text-danger') ?>
                        <span>Low Stock Alerts</span>
                    </h2>
                    <p class="fc-card-subtitle">Varieties at or below reorder threshold</p>
                </div>
                <a href="stock.php" class="btn btn-outline-secondary btn-sm">Restock Now</a>
            </div>
            <div class="table-responsive">
                <table class="fc-table">
                    <thead>
                        <tr>
                            <th>Fish Variety</th>
                            <th class="num-col">On Hand</th>
                            <th class="num-col">Reorder At</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($lowStock)): ?>
                            <tr>
                                <td colspan="4">
                                    <div class="empty-state py-4">
                                        <div class="empty-state-icon" style="background:#d1fae5;color:#059669;"><?= icon('check', 22) ?></div>
                                        <div class="fw-semibold text-dark">All fish varieties are well-stocked</div>
                                        <small>No items are currently below their reorder level.</small>
                                    </div>
                                </td>
                            </tr>
                        <?php else: foreach ($lowStock as $p): ?>
                            <?php $isOut = (float)$p['stock_quantity'] <= 0; ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= e($p['name']) ?></div>
                                    <small class="text-muted"><?= e($p['category_name'] ?? 'Uncategorized') ?></small>
                                </td>
                                <td class="num-col">
                                    <span class="fc-badge <?= $isOut ? 'fc-badge-danger' : 'fc-badge-warning' ?>">
                                        <?= formatQty($p['stock_quantity'], $p['unit']) ?>
                                    </span>
                                </td>
                                <td class="num-col text-muted"><?= formatQty($p['reorder_level'], $p['unit']) ?></td>
                                <td class="text-end">
                                    <a href="stock.php?restock=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-primary">Restock</a>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="fc-card h-100">
            <div class="fc-card-header">
                <div>
                    <h2 class="fc-card-title">Recent Stock Movements</h2>
                    <p class="fc-card-subtitle">Latest cold-room receipts and dispatches</p>
                </div>
                <a href="stock.php" class="btn btn-outline-secondary btn-sm">View All</a>
            </div>
            <div class="table-responsive">
                <table class="fc-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Direction</th>
                            <th class="num-col">Qty</th>
                            <th class="num-col">Total</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentStock)): ?>
                            <tr>
                                <td colspan="5">
                                    <div class="empty-state py-4">
                                        <div class="fw-semibold text-dark">No stock movements yet</div>
                                        <small>Record incoming shipments or complete a sale to see activity.</small>
                                    </div>
                                </td>
                            </tr>
                        <?php else: foreach ($recentStock as $s): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($s['product_name']) ?></td>
                                <td>
                                    <?php if ($s['type'] === 'in'): ?>
                                        <span class="fc-badge fc-badge-success"><?= icon('arrow-down-left', 12) ?> IN</span>
                                    <?php else: ?>
                                        <span class="fc-badge fc-badge-info"><?= icon('arrow-up-right', 12) ?> OUT</span>
                                    <?php endif; ?>
                                </td>
                                <td class="num-col"><?= formatQty($s['quantity'], $s['product_unit'] ?? '') ?></td>
                                <td class="num-col fw-semibold"><?= formatMoney($s['total_amount']) ?></td>
                                <td class="text-muted"><?= formatDate($s['transaction_date']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Recent Financial Ledger -->
<div class="fc-card">
    <div class="fc-card-header">
        <div>
            <h2 class="fc-card-title">Recent Financial Ledger</h2>
            <p class="fc-card-subtitle">Latest sales, purchases, expenses, and payment settlements</p>
        </div>
        <a href="ledger.php" class="btn btn-outline-secondary btn-sm">Full Ledger</a>
    </div>
    <div class="table-responsive">
        <table class="fc-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Category</th>
                    <th>Party</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th class="num-col text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentFinance)): ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty-state py-4">
                                <div class="fw-semibold text-dark">No ledger entries yet</div>
                                <small>Transactions from POS sales and stock purchases will appear here automatically.</small>
                            </div>
                        </td>
                    </tr>
                <?php else: foreach ($recentFinance as $f): ?>
                    <?php $isUnpaid = ($f['payment_status'] ?? 'paid') === 'unpaid'; ?>
                    <tr class="<?= $isUnpaid ? 'row-unpaid' : '' ?>">
                        <td class="text-muted"><?= formatDate($f['transaction_date']) ?></td>
                        <td>
                            <span class="fc-badge <?= $f['type'] === 'credit' ? 'fc-badge-success' : 'fc-badge-warning' ?>">
                                <?= ucfirst($f['type']) ?>
                            </span>
                        </td>
                        <td><?= ucfirst(str_replace('_', ' ', $f['category'])) ?></td>
                        <td>
                            <?= $f['party_name'] ? e($f['party_name']) : '<span class="text-muted">' . ucfirst($f['party_type'] ?? 'Walk-in') . '</span>' ?>
                        </td>
                        <td><?= e($f['description']) ?></td>
                        <td>
                            <span class="fc-badge <?= $isUnpaid ? 'fc-badge-danger' : 'fc-badge-success' ?>">
                                <?= $isUnpaid ? 'Unpaid' : 'Paid' ?>
                            </span>
                        </td>
                        <td class="num-col text-end fw-bold"><?= formatMoney($f['amount']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var series = <?= json_encode($dailySeries) ?>;
    var currency = <?= json_encode(CURRENCY) ?>;
    if (window.renderCashflowChart) {
        window.renderCashflowChart('cashflowChart', series, currency);
        window.addEventListener('resize', function () {
            window.renderCashflowChart('cashflowChart', series, currency);
        });
    }
});
</script>

<?php require_once 'inc/footer.php'; ?>
