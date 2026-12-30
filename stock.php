<?php
require_once 'config.php';
requireLogin();
require_once 'models/StockTransaction.php';
require_once 'models/Product.php';
require_once 'models/Customer.php';
require_once 'models/Supplier.php';

$stockT = new StockTransaction();
$prod = new Product();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'stock_in') {
            $stockT->stockIn($_POST + ['created_by' => $_SESSION['user_id']]);
            flash('success', 'Incoming fish shipment recorded and stock updated.');
        } elseif ($action === 'stock_out') {
            $stockT->stockOut($_POST + ['created_by' => $_SESSION['user_id']]);
            flash('success', 'Stock dispatch recorded and inventory updated.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    header('Location: stock.php');
    exit;
}

$products = $prod->getAll();
$customers = (new Customer())->getAll();
$suppliers = (new Supplier())->getAll();
$transactions = $stockT->getAll();
$restockId = isset($_GET['restock']) ? (int)$_GET['restock'] : 0;

$page_title = 'Stock Movements';
$page_subtitle = 'Receive supplier fish shipments and track cold-room dispatches';
require_once 'inc/header.php';
?>

<div class="row g-3 mb-4">
    <!-- Stock In Form -->
    <div class="col-lg-6">
        <div class="fc-card h-100">
            <div class="fc-card-header" style="border-top: 3px solid #10b981;">
                <div>
                    <h2 class="fc-card-title text-success">
                        <?= icon('arrow-down-left', 17) ?>
                        <span>Stock In (Receive Purchase)</span>
                    </h2>
                    <p class="fc-card-subtitle">Add fresh arrivals from suppliers into cold storage</p>
                </div>
                <span class="fc-badge fc-badge-success num" id="in-live-total"><?= CURRENCY ?>0.00</span>
            </div>
            <div class="fc-card-body">
                <form method="post" id="stock-in-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="stock_in">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Fish Product *</label>
                            <select name="product_id" id="in-product" class="form-select" required>
                                <option value="">Select fish variety...</option>
                                <?php foreach ($products as $p): ?>
                                    <option
                                        value="<?= (int)$p['id'] ?>"
                                        data-cost="<?= (float)$p['cost_price'] ?>"
                                        data-unit="<?= e($p['unit']) ?>"
                                        <?= $restockId === (int)$p['id'] ? 'selected' : '' ?>
                                    >
                                        <?= e($p['name']) ?> — Current: <?= formatQty($p['stock_quantity'], $p['unit']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">Quantity Received *</label>
                            <input type="number" name="quantity" id="in-qty" class="form-control" step="0.01" min="0.01" placeholder="e.g. 25" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">Unit Cost Price (<?= CURRENCY ?>) *</label>
                            <input type="number" name="unit_price" id="in-price" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-sm-7">
                            <label class="form-label">Supplier</label>
                            <select name="party_id" class="form-select">
                                <option value="">Cash / Direct Market Purchase</option>
                                <?php foreach ($suppliers as $s): ?>
                                    <option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label">Payment Status</label>
                            <select name="payment_status" class="form-select">
                                <option value="paid">Paid Immediately</option>
                                <option value="unpaid">Unpaid (On Credit)</option>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">Reference / Waybill</label>
                            <input type="text" name="reference" class="form-control" placeholder="e.g. PO-<?= date('md') ?>-01">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">Date *</label>
                            <input type="date" name="transaction_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Batch / Cold-Room Notes</label>
                            <input type="text" name="notes" class="form-control" placeholder="Temperature check, crate count, supplier batch...">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-success w-100 py-2">
                                <?= icon('arrow-down-left', 16) ?> Record Stock In
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Stock Out Form -->
    <div class="col-lg-6">
        <div class="fc-card h-100">
            <div class="fc-card-header" style="border-top: 3px solid #0284c7;">
                <div>
                    <h2 class="fc-card-title text-primary">
                        <?= icon('arrow-up-right', 17) ?>
                        <span>Stock Out (Direct Dispatch)</span>
                    </h2>
                    <p class="fc-card-subtitle">Quick single-item dispatch (for multi-item sales, use <a href="transaction.php">Fish POS</a>)</p>
                </div>
                <span class="fc-badge fc-badge-info num" id="out-live-total"><?= CURRENCY ?>0.00</span>
            </div>
            <div class="fc-card-body">
                <form method="post" id="stock-out-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="stock_out">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Fish Product *</label>
                            <select name="product_id" id="out-product" class="form-select" required>
                                <option value="">Select fish variety...</option>
                                <?php foreach ($products as $p): ?>
                                    <option
                                        value="<?= (int)$p['id'] ?>"
                                        data-price="<?= (float)$p['selling_price'] ?>"
                                        data-stock="<?= (float)$p['stock_quantity'] ?>"
                                        <?= (float)$p['stock_quantity'] <= 0 ? 'disabled' : '' ?>
                                    >
                                        <?= e($p['name']) ?> — Available: <?= formatQty($p['stock_quantity'], $p['unit']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">Quantity Dispatched *</label>
                            <input type="number" name="quantity" id="out-qty" class="form-control" step="0.01" min="0.01" placeholder="e.g. 5" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">Selling Price (<?= CURRENCY ?>) *</label>
                            <input type="number" name="unit_price" id="out-price" class="form-control" step="0.01" min="0" required>
                        </div>
                        <div class="col-sm-7">
                            <label class="form-label">Customer</label>
                            <select name="party_id" class="form-select">
                                <option value="">Walk-in Customer</option>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label">Payment Status</label>
                            <select name="payment_status" class="form-select">
                                <option value="paid">Paid Immediately</option>
                                <option value="unpaid">Unpaid (Credit)</option>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">Reference</label>
                            <input type="text" name="reference" class="form-control" placeholder="e.g. OUT-<?= date('md') ?>-01">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label">Date *</label>
                            <input type="date" name="transaction_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Dispatch Notes</label>
                            <input type="text" name="notes" class="form-control" placeholder="Delivery driver, cold box count, remarks...">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary w-100 py-2">
                                <?= icon('arrow-up-right', 16) ?> Record Stock Out
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Movement History -->
<div class="fc-card">
    <div class="fc-card-header">
        <div>
            <h2 class="fc-card-title">Stock Movement Log (<span id="stock-count"><?= count($transactions) ?></span>)</h2>
            <p class="fc-card-subtitle">Complete audit trail of all incoming purchases and outgoing dispatches</p>
        </div>
    </div>
    <div class="toolbar-bar">
        <div class="search-input-wrap">
            <?= icon('search', 16) ?>
            <input type="text" id="stock-search" class="form-control" placeholder="Search fish, reference, supplier, or customer...">
        </div>
        <select id="stock-type-filter" class="form-select" style="width:auto;min-width:150px;">
            <option value="">All Directions</option>
            <option value="in">Stock In (Purchases)</option>
            <option value="out">Stock Out (Sales)</option>
        </select>
    </div>
    <div class="table-responsive">
        <table class="fc-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Direction</th>
                    <th>Fish Variety</th>
                    <th class="num-col">Qty</th>
                    <th class="num-col">Unit Price</th>
                    <th class="num-col">Total</th>
                    <th>Party</th>
                    <th>Reference</th>
                    <th>Recorded By</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($transactions as $t): ?>
                <tr class="stock-row" data-type="<?= e($t['type']) ?>">
                    <td class="text-muted"><?= formatDate($t['transaction_date']) ?></td>
                    <td>
                        <?php if ($t['type'] === 'in'): ?>
                            <span class="fc-badge fc-badge-success"><?= icon('arrow-down-left', 12) ?> IN</span>
                        <?php else: ?>
                            <span class="fc-badge fc-badge-info"><?= icon('arrow-up-right', 12) ?> OUT</span>
                        <?php endif; ?>
                    </td>
                    <td class="fw-semibold"><?= e($t['product_name'] ?? '—') ?></td>
                    <td class="num-col"><?= formatQty($t['quantity'], $t['product_unit'] ?? '') ?></td>
                    <td class="num-col text-muted"><?= formatMoney($t['unit_price']) ?></td>
                    <td class="num-col fw-bold"><?= formatMoney($t['total_amount']) ?></td>
                    <td>
                        <?php if (!empty($t['party_name'])): ?>
                            <span class="fw-medium"><?= e($t['party_name']) ?></span>
                        <?php else: ?>
                            <span class="text-muted"><?= $t['type'] === 'in' ? 'Direct Purchase' : 'Walk-in' ?></span>
                        <?php endif; ?>
                    </td>
                    <td><code class="small"><?= e($t['reference'] ?: '—') ?></code></td>
                    <td class="text-muted small"><?= e($t['created_by_name'] ?? 'System') ?></td>
                </tr>
                <?php endforeach; ?>
                <tr id="stock-empty" style="<?= empty($transactions) ? '' : 'display:none;' ?>">
                    <td colspan="9">
                        <div class="empty-state">
                            <div class="fw-semibold text-dark">No stock movements found</div>
                            <small>Record an incoming purchase or complete a POS sale to populate this log.</small>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var currency = <?= json_encode(CURRENCY) ?>;

    function bindCalc(prodSelId, qtyId, priceId, totalId, priceAttr) {
        var prodSel = document.getElementById(prodSelId);
        var qtyEl = document.getElementById(qtyId);
        var priceEl = document.getElementById(priceId);
        var totalEl = document.getElementById(totalId);

        function updateTotal() {
            var q = parseFloat(qtyEl.value) || 0;
            var p = parseFloat(priceEl.value) || 0;
            totalEl.textContent = currency + (q * p).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function fillPrice() {
            var opt = prodSel.options[prodSel.selectedIndex];
            if (opt && opt.dataset[priceAttr]) {
                priceEl.value = opt.dataset[priceAttr];
            }
            updateTotal();
        }

        prodSel.addEventListener('change', fillPrice);
        qtyEl.addEventListener('input', updateTotal);
        priceEl.addEventListener('input', updateTotal);
        if (prodSel.value) fillPrice();
    }

    bindCalc('in-product', 'in-qty', 'in-price', 'in-live-total', 'cost');
    bindCalc('out-product', 'out-qty', 'out-price', 'out-live-total', 'price');

    initTableFilter({
        searchInput: '#stock-search',
        filters: [{ selector: '#stock-type-filter', attr: 'data-type' }],
        rowSelector: '.stock-row',
        emptySelector: '#stock-empty',
        countSelector: '#stock-count'
    });
});
</script>

<?php require_once 'inc/footer.php'; ?>
