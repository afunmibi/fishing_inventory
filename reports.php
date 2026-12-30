<?php
require_once 'config.php';
requireLogin();
require_once 'models/Report.php';
require_once 'models/Product.php';

$report = new Report();
$prodModel = new Product();

// Resolve preset or custom date range
$preset = $_GET['preset'] ?? '';
$today = date('Y-m-d');

if ($preset === 'today') {
    $from = $today;
    $to = $today;
} elseif ($preset === '7d') {
    $from = date('Y-m-d', strtotime('-6 days'));
    $to = $today;
} elseif ($preset === 'month') {
    $from = date('Y-m-01');
    $to = $today;
} elseif ($preset === '30d') {
    $from = date('Y-m-d', strtotime('-29 days'));
    $to = $today;
} elseif ($preset === 'all') {
    $from = '2020-01-01';
    $to = $today;
} else {
    $from = valid_date($_GET['from'] ?? null, date('Y-m-d', strtotime('-29 days')));
    $to = valid_date($_GET['to'] ?? null, $today);
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
}

// Handle CSV exports (with Excel formula-injection neutralization)
if (!empty($_GET['export'])) {
    $exportType = $_GET['export'];
    header('Content-Type: text/csv; charset=utf-8');
    $out = fopen('php://output', 'w');
    $writeCsvRow = function (array $cols) use ($out): void {
        fputcsv($out, array_map('csv_safe', $cols));
    };

    if ($exportType === 'pnl') {
        $s = $report->getFinancialSummary($from, $to);
        header('Content-Disposition: attachment; filename="fishcool-pnl-' . $from . '-to-' . $to . '.csv"');
        $writeCsvRow(['FishCool Co. Profit & Loss Summary', $from . ' to ' . $to]);
        $writeCsvRow(['Line Item', 'Amount']);
        $writeCsvRow(['Gross Fish Sales', $s['gross_sales']]);
        $writeCsvRow(['Estimated Cost of Goods Sold (COGS)', -$s['estimated_cogs']]);
        $writeCsvRow(['Gross Profit', $s['gross_profit']]);
        $writeCsvRow(['Operating Expenses', -$s['total_expenses']]);
        $writeCsvRow(['Net Operating Profit', $s['net_operating_profit']]);
        $writeCsvRow(['Stock Purchases (Cash/Credit)', $s['total_purchases']]);
        $writeCsvRow(['Net Cashflow (Inflows - Outflows)', $s['net_cashflow']]);
    } elseif ($exportType === 'profitability') {
        header('Content-Disposition: attachment; filename="fishcool-fish-profitability-' . $from . '-to-' . $to . '.csv"');
        $writeCsvRow(['Fish Variety', 'Category', 'Qty Sold', 'Unit', 'Revenue', 'Estimated COGS', 'Gross Profit', 'Margin %']);
        foreach ($report->getProductProfitability($from, $to) as $r) {
            $rev = (float)$r['revenue'];
            $cost = (float)$r['est_cost'];
            $profit = $rev - $cost;
            $margin = $rev > 0 ? round(($profit / $rev) * 100, 1) : 0;
            $writeCsvRow([$r['name'], $r['category_name'], $r['qty_sold'], $r['unit'], $rev, $cost, $profit, $margin . '%']);
        }
    } elseif ($exportType === 'inventory') {
        header('Content-Disposition: attachment; filename="fishcool-inventory-health-' . $today . '.csv"');
        $writeCsvRow(['Fish Variety', 'Category', 'On Hand', 'Unit', 'Reorder Level', '30d Sold', 'Est Days Left', 'Cost Value', 'Retail Value', 'Unrealized Profit']);
        foreach ($report->getInventoryHealth(30) as $p) {
            $qty = (float)$p['stock_quantity'];
            $daily = (float)$p['qty_sold_30d'] / 30;
            $daysLeft = $daily > 0 ? round($qty / $daily) : 'N/A';
            $writeCsvRow([$p['name'], $p['category_name'], $qty, $p['unit'], $p['reorder_level'], $p['qty_sold_30d'], $daysLeft, $p['cost_value'], $p['retail_value'], (float)$p['retail_value'] - (float)$p['cost_value']]);
        }
    } elseif ($exportType === 'ledger') {
        header('Content-Disposition: attachment; filename="fishcool-ledger-' . $from . '-to-' . $to . '.csv"');
        $writeCsvRow(['Date', 'Type', 'Category', 'Party', 'Reference', 'Status', 'Amount', 'Description']);
        foreach ($report->getLedgerForExport($from, $to) as $row) {
            $writeCsvRow([$row['transaction_date'], $row['type'], $row['category'], $row['party_name'], $row['reference'], $row['payment_status'], $row['amount'], $row['description']]);
        }
    }
    fclose($out);
    exit;
}

$summary = $report->getFinancialSummary($from, $to);
$comparison = $preset === 'all' ? null : $report->getPeriodComparison($from, $to);
$dailySeries = $report->getDailySeries($from, $to);
$productRows = $report->getProductProfitability($from, $to);
$categoryRows = $report->getCategoryBreakdown($from, $to);
$inventoryHealth = $report->getInventoryHealth(30);
$topCustomers = $report->getTopCustomers($from, $to, 10);
$topSuppliers = $report->getTopSuppliers($from, $to, 10);
$invStats = $prodModel->getInventoryStats();

$totalPeriodRevenue = array_sum(array_map(fn($r) => (float)$r['revenue'], $productRows));

// Build Donut Chart segments (Category Revenue, or Stock Value fallback if no sales yet)
$palette = ['#0ea5e9', '#10b981', '#6366f1', '#f59e0b', '#ec4899', '#14b8a6', '#8b5cf6'];
$donutMode = $totalPeriodRevenue > 0 ? 'revenue' : 'stock';
$donutSegments = [];
foreach ($categoryRows as $idx => $catRow) {
    $val = $donutMode === 'revenue' ? (float)$catRow['period_revenue'] : (float)$catRow['stock_retail_value'];
    if ($val > 0) {
        $donutSegments[] = [
            'label' => $catRow['category_name'],
            'value' => $val,
            'color' => $palette[$idx % count($palette)],
        ];
    }
}

$deltaBadge = function (?float $delta, bool $invertColor = false): string {
    if ($delta === null) return '';
    $isUp = $delta >= 0;
    $good = $invertColor ? !$isUp : $isUp;
    $cls = $good ? 'fc-badge-success' : 'fc-badge-danger';
    $sign = $isUp ? '+' : '';
    return '<span class="fc-badge ' . $cls . '">' . $sign . number_format($delta, 1) . '% vs prev</span>';
};

$page_title = 'Reports & Analytics';
$page_subtitle = 'Executive P&L, fish margins, cold-room velocity, and credit intelligence';
require_once 'inc/header.php';
?>

<!-- Date Range & Export Toolbar -->
<div class="fc-card mb-4 no-print">
    <div class="fc-card-body py-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex gap-1 preset-pills-scroll">
                <a href="reports.php?preset=today" class="cat-pill text-decoration-none <?= $preset === 'today' ? 'active' : '' ?>">Today</a>
                <a href="reports.php?preset=7d" class="cat-pill text-decoration-none <?= $preset === '7d' ? 'active' : '' ?>">7 Days</a>
                <a href="reports.php?preset=month" class="cat-pill text-decoration-none <?= $preset === 'month' ? 'active' : '' ?>">This Month</a>
                <a href="reports.php?preset=30d" class="cat-pill text-decoration-none <?= ($preset === '30d' || ($preset === '' && empty($_GET['from']))) ? 'active' : '' ?>">30 Days</a>
                <a href="reports.php?preset=all" class="cat-pill text-decoration-none <?= $preset === 'all' ? 'active' : '' ?>">All Time</a>
            </div>

            <form method="get" class="d-flex flex-wrap align-items-center gap-2 w-100 w-lg-auto justify-content-lg-end">
                <div class="d-flex align-items-center gap-2 flex-grow-1 flex-sm-grow-0">
                    <input type="date" name="from" class="form-control form-control-sm flex-grow-1" value="<?= e($from) ?>" aria-label="From date">
                    <span class="text-muted small">to</span>
                    <input type="date" name="to" class="form-control form-control-sm flex-grow-1" value="<?= e($to) ?>" aria-label="To date">
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                    <div class="dropdown">
                        <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            <?= icon('download', 14) ?> Export
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="reports.php?from=<?= e($from) ?>&to=<?= e($to) ?>&export=pnl">P&amp;L Summary CSV</a></li>
                            <li><a class="dropdown-item" href="reports.php?from=<?= e($from) ?>&to=<?= e($to) ?>&export=profitability">Fish Profitability CSV</a></li>
                            <li><a class="dropdown-item" href="reports.php?export=inventory">Cold-Room Inventory Health CSV</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="reports.php?from=<?= e($from) ?>&to=<?= e($to) ?>&export=ledger">Full Ledger Transactions CSV</a></li>
                        </ul>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                        <?= icon('printer', 14) ?> Print
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Executive KPI Strip -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#0284c7;--kpi-icon-bg:#e0f2fe;">
            <div class="kpi-top">
                <span class="kpi-label">Gross Fish Sales</span>
                <span class="kpi-icon"><?= icon('trend-up', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($summary['gross_sales']) ?></div>
            <div class="kpi-meta">
                <span><?= $summary['sales_count'] ?> orders &bull; Avg <?= formatMoney($summary['avg_order_value']) ?></span>
                <?= $comparison ? $deltaBadge($comparison['sales_delta']) : '' ?>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#10b981;--kpi-icon-bg:#d1fae5;">
            <div class="kpi-top">
                <span class="kpi-label">Est. Gross Profit</span>
                <span class="kpi-icon"><?= icon('chart', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($summary['gross_profit']) ?></div>
            <div class="kpi-meta">
                <span class="fc-badge fc-badge-success"><?= number_format($summary['margin_pct'], 1) ?>% margin</span>
                <?= $comparison ? $deltaBadge($comparison['profit_delta']) : '' ?>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#f59e0b;--kpi-icon-bg:#fef3c7;">
            <div class="kpi-top">
                <span class="kpi-label">Total Outflows</span>
                <span class="kpi-icon"><?= icon('trend-down', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($summary['total_outflows']) ?></div>
            <div class="kpi-meta">
                <span>Purchases <?= formatMoney($summary['total_purchases']) ?> &bull; Exp <?= formatMoney($summary['total_expenses']) ?></span>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:<?= $summary['net_operating_profit'] >= 0 ? '#6366f1' : '#ef4444' ?>;--kpi-icon-bg:<?= $summary['net_operating_profit'] >= 0 ? '#e0e7ff' : '#fee2e2' ?>;">
            <div class="kpi-top">
                <span class="kpi-label">Net Operating Profit</span>
                <span class="kpi-icon"><?= icon('wallet', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($summary['net_operating_profit']) ?></div>
            <div class="kpi-meta">
                <span>Gross profit minus expenses</span>
            </div>
        </div>
    </div>
</div>

<!-- Interactive Report Navigation Tabs -->
<div class="report-tabs no-print" id="report-tabs">
    <button type="button" class="report-tab-btn active" data-tab="overview">
        <?= icon('chart', 16) ?> Overview &amp; P&amp;L
    </button>
    <button type="button" class="report-tab-btn" data-tab="margins">
        <?= icon('fish', 16) ?> Fish Margins &amp; Categories
    </button>
    <button type="button" class="report-tab-btn" data-tab="inventory">
        <?= icon('snowflake', 16) ?> Cold-Room Stock Health
    </button>
    <button type="button" class="report-tab-btn" data-tab="partners">
        <?= icon('users', 16) ?> Receivables &amp; Payables
    </button>
</div>

<!-- TAB 1: Overview & P&L -->
<section class="report-pane active" data-pane="overview">
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="fc-card h-100">
                <div class="fc-card-header">
                    <div>
                        <h2 class="fc-card-title">Interactive Cashflow Trend</h2>
                        <p class="fc-card-subtitle">Hover any day to inspect inflows, outflows, and net cashflow (<?= formatDate($from) ?> &ndash; <?= formatDate($to) ?>)</p>
                    </div>
                    <div class="chart-legend">
                        <span><i class="legend-dot" style="background:#0ea5e9;"></i>Inflows</span>
                        <span><i class="legend-dot" style="background:#f59e0b;"></i>Outflows</span>
                    </div>
                </div>
                <div class="fc-card-body">
                    <?php if (empty($dailySeries)): ?>
                        <div class="empty-state py-5">
                            <div class="fw-semibold text-dark">No financial activity in this date range</div>
                            <small>Expand the date range or record a sale on the Fish POS.</small>
                        </div>
                    <?php else: ?>
                        <div class="chart-wrap">
                            <canvas id="reportCashflowChart"></canvas>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="fc-card h-100">
                <div class="fc-card-header">
                    <div>
                        <h2 class="fc-card-title">Profit &amp; Loss Statement</h2>
                        <p class="fc-card-subtitle"><?= formatDate($from) ?> &ndash; <?= formatDate($to) ?></p>
                    </div>
                    <a href="reports.php?from=<?= e($from) ?>&to=<?= e($to) ?>&export=pnl" class="btn btn-outline-secondary btn-sm no-print">CSV</a>
                </div>
                <div class="fc-card-body">
                    <div class="pnl-row">
                        <span class="text-muted">Gross Fish Sales</span>
                        <strong class="num text-dark"><?= formatMoney($summary['gross_sales']) ?></strong>
                    </div>
                    <div class="pnl-row">
                        <span class="text-muted">Less: Estimated COGS</span>
                        <span class="num text-danger">-<?= formatMoney($summary['estimated_cogs']) ?></span>
                    </div>
                    <div class="pnl-row subtotal">
                        <span>Gross Profit (<?= number_format($summary['margin_pct'], 1) ?>%)</span>
                        <span class="num text-success"><?= formatMoney($summary['gross_profit']) ?></span>
                    </div>
                    <div class="pnl-row">
                        <span class="text-muted">Less: Operating Expenses</span>
                        <span class="num text-danger">-<?= formatMoney($summary['total_expenses']) ?></span>
                    </div>
                    <div class="pnl-row total">
                        <span>Net Operating Profit</span>
                        <span class="num <?= $summary['net_operating_profit'] >= 0 ? 'text-success' : 'text-danger' ?>">
                            <?= formatMoney($summary['net_operating_profit']) ?>
                        </span>
                    </div>
                    <div class="mt-3 pt-2 border-top small text-muted d-flex justify-content-between">
                        <span>Unpaid Sales in Period</span>
                        <strong class="num text-dark"><?= formatMoney($summary['unpaid_sales']) ?></strong>
                    </div>
                    <div class="mt-1 small text-muted d-flex justify-content-between">
                        <span>Net Cashflow (All Entries)</span>
                        <strong class="num text-dark"><?= formatMoney($summary['net_cashflow']) ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- TAB 2: Fish Margins & Categories -->
<section class="report-pane" data-pane="margins">
    <div class="row g-3 mb-4">
        <div class="col-lg-5">
            <div class="fc-card h-100">
                <div class="fc-card-header">
                    <div>
                        <h2 class="fc-card-title">Category Mix (<?= $donutMode === 'revenue' ? 'Period Sales' : 'Stock Value' ?>)</h2>
                        <p class="fc-card-subtitle">Revenue distribution across fish categories</p>
                    </div>
                </div>
                <div class="fc-card-body">
                    <?php if (empty($donutSegments)): ?>
                        <div class="empty-state py-4">
                            <div class="fw-semibold text-dark">No category data yet</div>
                        </div>
                    <?php else: ?>
                        <div class="donut-layout">
                            <canvas id="categoryDonutChart"></canvas>
                            <div class="donut-legend">
                                <?php
                                $donutTotal = array_sum(array_map(fn($s) => $s['value'], $donutSegments));
                                foreach ($donutSegments as $seg):
                                    $pct = $donutTotal > 0 ? ($seg['value'] / $donutTotal) * 100 : 0;
                                ?>
                                <div class="donut-legend-item">
                                    <span class="d-flex align-items-center gap-2">
                                        <i class="legend-dot m-0" style="background:<?= $seg['color'] ?>;"></i>
                                        <span class="fw-semibold text-dark"><?= e($seg['label']) ?></span>
                                    </span>
                                    <span class="num text-muted">
                                        <strong class="text-dark"><?= formatMoney($seg['value']) ?></strong>
                                        (<?= number_format($pct, 0) ?>%)
                                    </span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="fc-card h-100">
                <div class="fc-card-header">
                    <div>
                        <h2 class="fc-card-title">Category Performance Table</h2>
                        <p class="fc-card-subtitle">Units sold vs current stock value per category</p>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="fc-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th class="num-col">Qty Sold</th>
                                <th class="num-col">Period Revenue</th>
                                <th class="num-col text-end">Stock Retail Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categoryRows as $c): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($c['category_name']) ?></div>
                                    <small class="text-muted"><?= (int)$c['variety_count'] ?> varieties</small>
                                </td>
                                <td class="num-col"><?= formatQty($c['qty_sold']) ?></td>
                                <td class="num-col fw-bold"><?= formatMoney($c['period_revenue']) ?></td>
                                <td class="num-col text-end text-muted"><?= formatMoney($c['stock_retail_value']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="fc-card">
        <div class="fc-card-header">
            <div>
                <h2 class="fc-card-title">Fish Variety Profitability (<span id="profit-count"><?= count($productRows) ?></span>)</h2>
                <p class="fc-card-subtitle">Gross profit and margin contribution for each variety sold in this period</p>
            </div>
            <a href="reports.php?from=<?= e($from) ?>&to=<?= e($to) ?>&export=profitability" class="btn btn-outline-secondary btn-sm no-print">
                <?= icon('download', 14) ?> Export CSV
            </a>
        </div>
        <div class="toolbar-bar no-print">
            <div class="search-input-wrap">
                <?= icon('search', 16) ?>
                <input type="text" id="profit-search" class="form-control" placeholder="Search fish variety or category...">
            </div>
        </div>
        <div class="table-responsive">
            <table class="fc-table">
                <thead>
                    <tr>
                        <th>Fish Variety</th>
                        <th>Category</th>
                        <th class="num-col">Qty Sold</th>
                        <th class="num-col">Revenue</th>
                        <th class="num-col">Est. COGS</th>
                        <th class="num-col">Gross Profit</th>
                        <th class="num-col">Margin</th>
                        <th class="num-col text-end">Rev Share</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($productRows)): ?>
                        <tr>
                            <td colspan="8">
                                <div class="empty-state py-4">
                                    <div class="fw-semibold text-dark">No fish sales in this date range</div>
                                    <small>Complete sales on the Fish POS to see per-variety profit margins.</small>
                                </div>
                            </td>
                        </tr>
                    <?php else: foreach ($productRows as $r):
                        $rev = (float)$r['revenue'];
                        $cost = (float)$r['est_cost'];
                        $profit = $rev - $cost;
                        $margin = $rev > 0 ? ($profit / $rev) * 100 : 0;
                        $share = $totalPeriodRevenue > 0 ? ($rev / $totalPeriodRevenue) * 100 : 0;
                    ?>
                    <tr class="profit-row">
                        <td class="fw-bold text-dark"><?= e($r['name']) ?></td>
                        <td><span class="fc-badge fc-badge-info"><?= e($r['category_name'] ?? 'Uncategorized') ?></span></td>
                        <td class="num-col"><?= formatQty($r['qty_sold'], $r['unit']) ?></td>
                        <td class="num-col fw-semibold"><?= formatMoney($rev) ?></td>
                        <td class="num-col text-muted"><?= formatMoney($cost) ?></td>
                        <td class="num-col fw-bold text-success"><?= formatMoney($profit) ?></td>
                        <td class="num-col">
                            <span class="fc-badge <?= $margin >= 15 ? 'fc-badge-success' : 'fc-badge-neutral' ?>">
                                <?= number_format($margin, 1) ?>%
                            </span>
                        </td>
                        <td class="num-col text-end">
                            <div class="fw-semibold"><?= number_format($share, 1) ?>%</div>
                            <div class="stock-meter ms-auto"><div class="stock-meter-fill" style="width:<?= min(100, round($share)) ?>%;background:#0ea5e9;"></div></div>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                    <tr id="profit-empty" style="display:none;"><td colspan="8"><div class="empty-state py-3">No matching varieties.</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- TAB 3: Cold-Room Inventory Health & Velocity -->
<section class="report-pane" data-pane="inventory">
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="kpi-card" style="--kpi-accent:#0284c7;--kpi-icon-bg:#e0f2fe;">
                <div class="kpi-top"><span class="kpi-label">Retail Stock Value</span><span class="kpi-icon"><?= icon('layers', 18) ?></span></div>
                <div class="kpi-value"><?= formatMoney($invStats['retail_value']) ?></div>
                <div class="kpi-meta"><?= formatQty($invStats['total_units']) ?> total units across <?= $invStats['total_products'] ?> varieties</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="kpi-card" style="--kpi-accent:#10b981;--kpi-icon-bg:#d1fae5;">
                <div class="kpi-top"><span class="kpi-label">Unrealized Gross Profit</span><span class="kpi-icon"><?= icon('trend-up', 18) ?></span></div>
                <div class="kpi-value"><?= formatMoney($invStats['estimated_profit']) ?></div>
                <div class="kpi-meta">Cost basis: <strong class="text-dark num"><?= formatMoney($invStats['cost_value']) ?></strong></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="kpi-card" style="--kpi-accent:<?= $invStats['low_stock_count'] > 0 ? '#ef4444' : '#10b981' ?>;--kpi-icon-bg:<?= $invStats['low_stock_count'] > 0 ? '#fee2e2' : '#d1fae5' ?>;">
                <div class="kpi-top"><span class="kpi-label">Restock Alerts</span><span class="kpi-icon"><?= icon('alert', 18) ?></span></div>
                <div class="kpi-value"><?= $invStats['low_stock_count'] ?></div>
                <div class="kpi-meta"><?= $invStats['out_of_stock_count'] ?> varieties currently at zero stock</div>
            </div>
        </div>
    </div>

    <div class="fc-card">
        <div class="fc-card-header">
            <div>
                <h2 class="fc-card-title">Cold-Room Inventory Valuation &amp; Runway</h2>
                <p class="fc-card-subtitle">Estimated days of supply based on trailing 30-day sales velocity</p>
            </div>
            <a href="reports.php?export=inventory" class="btn btn-outline-secondary btn-sm no-print">
                <?= icon('download', 14) ?> Export CSV
            </a>
        </div>
        <div class="table-responsive">
            <table class="fc-table">
                <thead>
                    <tr>
                        <th>Fish Variety</th>
                        <th class="num-col">On Hand</th>
                        <th class="num-col">30d Sold</th>
                        <th class="num-col">Est. Runway</th>
                        <th class="num-col">Cost Value</th>
                        <th class="num-col">Retail Value</th>
                        <th class="text-end no-print">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inventoryHealth as $item):
                        $qty = (float)$item['stock_quantity'];
                        $reorder = (float)$item['reorder_level'];
                        $sold30 = (float)$item['qty_sold_30d'];
                        $dailyRate = $sold30 / 30;
                        $daysLeft = $dailyRate > 0 ? (int)floor($qty / $dailyRate) : null;
                        $needsRestock = $qty <= 0 || ($reorder > 0 && $qty <= $reorder) || ($daysLeft !== null && $daysLeft <= 7);
                    ?>
                    <tr>
                        <td>
                            <div class="fw-bold text-dark"><?= e($item['name']) ?></div>
                            <small class="text-muted"><?= e($item['category_name'] ?? 'Fish') ?> &bull; Reorder @ <?= formatQty($reorder, $item['unit']) ?></small>
                        </td>
                        <td class="num-col">
                            <span class="fc-badge <?= $qty <= 0 ? 'fc-badge-danger' : ($needsRestock ? 'fc-badge-warning' : 'fc-badge-success') ?>">
                                <?= formatQty($qty, $item['unit']) ?>
                            </span>
                        </td>
                        <td class="num-col text-muted"><?= formatQty($sold30, $item['unit']) ?></td>
                        <td class="num-col">
                            <?php if ($qty <= 0): ?>
                                <span class="fc-badge fc-badge-danger">Depleted</span>
                            <?php elseif ($daysLeft === null): ?>
                                <span class="text-muted small">No recent sales</span>
                            <?php elseif ($daysLeft <= 7): ?>
                                <span class="fc-badge fc-badge-danger">~<?= $daysLeft ?> days</span>
                            <?php elseif ($daysLeft <= 21): ?>
                                <span class="fc-badge fc-badge-warning">~<?= $daysLeft ?> days</span>
                            <?php else: ?>
                                <span class="fc-badge fc-badge-success">~<?= $daysLeft ?> days</span>
                            <?php endif; ?>
                        </td>
                        <td class="num-col text-muted"><?= formatMoney($item['cost_value']) ?></td>
                        <td class="num-col fw-bold"><?= formatMoney($item['retail_value']) ?></td>
                        <td class="text-end no-print">
                            <a href="stock.php?restock=<?= (int)$item['id'] ?>" class="btn btn-sm btn-outline-primary">Restock</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- TAB 4: Receivables & Payables -->
<section class="report-pane" data-pane="partners">
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="fc-card h-100">
                <div class="fc-card-header">
                    <div>
                        <h2 class="fc-card-title">Top Customers &amp; Receivables</h2>
                        <p class="fc-card-subtitle">Period spend and open credit balances</p>
                    </div>
                    <a href="customers.php" class="btn btn-outline-secondary btn-sm no-print">Manage</a>
                </div>
                <div class="table-responsive">
                    <table class="fc-table">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th class="num-col">Orders</th>
                                <th class="num-col">Period Spend</th>
                                <th class="num-col text-end">Owed</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($topCustomers)): ?>
                                <tr><td colspan="4"><div class="empty-state py-4"><div class="fw-semibold text-dark">No customer activity yet</div><small>Link sales to registered customers on the Fish POS.</small></div></td></tr>
                            <?php else: foreach ($topCustomers as $cu): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= e($cu['name']) ?></div>
                                        <small class="text-muted"><?= e($cu['phone'] ?: 'No phone') ?></small>
                                    </td>
                                    <td class="num-col"><?= (int)$cu['order_count'] ?></td>
                                    <td class="num-col fw-bold"><?= formatMoney($cu['total_spent']) ?></td>
                                    <td class="num-col text-end">
                                        <span class="fc-badge <?= (float)$cu['balance'] > 0 ? 'fc-badge-warning' : 'fc-badge-success' ?>">
                                            <?= (float)$cu['balance'] > 0 ? formatMoney($cu['balance']) : 'Settled' ?>
                                        </span>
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
                        <h2 class="fc-card-title">Top Suppliers &amp; Payables</h2>
                        <p class="fc-card-subtitle">Period stock supply volume and unpaid balances</p>
                    </div>
                    <a href="suppliers.php" class="btn btn-outline-secondary btn-sm no-print">Manage</a>
                </div>
                <div class="table-responsive">
                    <table class="fc-table">
                        <thead>
                            <tr>
                                <th>Supplier</th>
                                <th class="num-col">Shipments</th>
                                <th class="num-col">Period Volume</th>
                                <th class="num-col text-end">Payable</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($topSuppliers)): ?>
                                <tr><td colspan="4"><div class="empty-state py-4"><div class="fw-semibold text-dark">No supplier activity yet</div><small>Record supplier stock shipments on Stock Movements.</small></div></td></tr>
                            <?php else: foreach ($topSuppliers as $su): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= e($su['name']) ?></div>
                                        <small class="text-muted"><?= e($su['phone'] ?: 'No phone') ?></small>
                                    </td>
                                    <td class="num-col"><?= (int)$su['purchase_count'] ?></td>
                                    <td class="num-col fw-bold"><?= formatMoney($su['total_supplied']) ?></td>
                                    <td class="num-col text-end">
                                        <span class="fc-badge <?= (float)$su['balance'] > 0 ? 'fc-badge-warning' : 'fc-badge-success' ?>">
                                            <?= (float)$su['balance'] > 0 ? formatMoney($su['balance']) : 'Settled' ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var currency = <?= json_encode(CURRENCY) ?>;
    var dailySeries = <?= json_encode($dailySeries) ?>;
    var donutSegments = <?= json_encode($donutSegments) ?>;

    function drawActiveCharts() {
        var cashCanvas = document.getElementById('reportCashflowChart');
        if (cashCanvas && cashCanvas.offsetParent !== null && dailySeries.length) {
            window.renderCashflowChart('reportCashflowChart', dailySeries, currency);
        }
        var donutCanvas = document.getElementById('categoryDonutChart');
        if (donutCanvas && donutCanvas.offsetParent !== null && donutSegments.length) {
            window.renderDonutChart('categoryDonutChart', donutSegments, currency);
        }
    }

    // Tab switching with hash persistence
    var tabButtons = document.querySelectorAll('.report-tab-btn');
    var panes = document.querySelectorAll('.report-pane');

    function activateTab(tabName) {
        tabButtons.forEach(function (b) { b.classList.toggle('active', b.dataset.tab === tabName); });
        panes.forEach(function (p) { p.classList.toggle('active', p.dataset.pane === tabName); });
        if (history.replaceState) {
            history.replaceState(null, '', '#' + tabName);
        }
        setTimeout(drawActiveCharts, 10);
    }

    tabButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activateTab(btn.dataset.tab);
        });
    });

    var initialHash = (window.location.hash || '').replace('#', '');
    if (['overview', 'margins', 'inventory', 'partners'].indexOf(initialHash) !== -1) {
        activateTab(initialHash);
    } else {
        drawActiveCharts();
    }

    window.addEventListener('resize', drawActiveCharts);

    initTableFilter({
        searchInput: '#profit-search',
        rowSelector: '.profit-row',
        emptySelector: '#profit-empty',
        countSelector: '#profit-count'
    });
});
</script>

<?php require_once 'inc/footer.php'; ?>
