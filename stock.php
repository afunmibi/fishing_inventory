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
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'stock_in') {
            $stockT->stockIn($_POST + ['created_by' => $_SESSION['user_id']]);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Stock received.'];
        } elseif ($action === 'stock_out') {
            $stockT->stockOut($_POST + ['created_by' => $_SESSION['user_id']]);
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Stock issued.'];
        }
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => $e->getMessage()];
    }
    header('Location: stock.php');
    exit;
}

$products = $prod->getAll();
$customers = (new Customer())->getAll();
$suppliers = (new Supplier())->getAll();
$transactions = $stockT->getAll();
$page_title = 'Stock Movements';
require_once 'inc/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-success text-white">Stock In (Purchase)</div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="stock_in">
                    <div class="mb-3">
                        <label class="form-label">Product</label>
                        <select name="product_id" class="form-select" required>
                            <option value="">Select product</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> (Stock: <?= $p['stock_quantity'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Quantity</label>
                            <input type="number" name="quantity" class="form-control" step="0.01" min="0.01" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Unit Price (<?= CURRENCY ?>)</label>
                            <input type="number" name="unit_price" class="form-control" step="0.01" min="0" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Supplier</label>
                        <select name="party_id" class="form-select">
                            <option value="">None (Cash purchase)</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="party_type" value="supplier">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Reference</label>
                            <input type="text" name="reference" class="form-control" placeholder="INV-001" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Date</label>
                            <input type="date" name="transaction_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
                    </div>
                    <button class="btn btn-success w-100">Record Stock In</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-danger text-white">Stock Out (Sale)</div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="stock_out">
                    <div class="mb-3">
                        <label class="form-label">Product</label>
                        <select name="product_id" class="form-select" required>
                            <option value="">Select product</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> (Stock: <?= $p['stock_quantity'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Quantity</label>
                            <input type="number" name="quantity" class="form-control" step="0.01" min="0.01" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Selling Price (<?= CURRENCY ?>)</label>
                            <input type="number" name="unit_price" class="form-control" step="0.01" min="0" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Customer</label>
                        <select name="party_id" class="form-select">
                            <option value="">None (Cash sale)</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?> (Bal: <?= formatMoney($c['balance']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="party_type" value="customer">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Reference</label>
                            <input type="text" name="reference" class="form-control" placeholder="SALE-001" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Date</label>
                            <input type="date" name="transaction_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
                    </div>
                    <button class="btn btn-danger w-100">Record Stock Out</button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header">Transaction History</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Date</th><th>Type</th><th>Product</th><th>Qty</th><th>Unit Price</th><th>Total</th><th>Reference</th><th>Party</th><th>By</th></tr></thead>
                <tbody>
                    <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td><?= formatDate($t['transaction_date']) ?></td>
                        <td><span class="badge bg-<?= $t['type'] == 'in' ? 'success' : 'danger' ?>"><?= strtoupper($t['type']) ?></span></td>
                        <td><?= htmlspecialchars($t['product_name'] ?? '') ?></td>
                        <td><?= $t['quantity'] ?></td>
                        <td><?= formatMoney($t['unit_price']) ?></td>
                        <td><strong><?= formatMoney($t['total_amount']) ?></strong></td>
                        <td><?= htmlspecialchars($t['reference'] ?? '') ?></td>
                        <td><?= htmlspecialchars($t['party_type'] ?? '') ?></td>
                        <td><?= htmlspecialchars($t['created_by_name'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once 'inc/footer.php'; ?>
