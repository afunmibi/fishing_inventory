<?php
require_once 'config.php';
requireLogin();
require_once 'models/FinanceTransaction.php';

$fin = new FinanceTransaction();

// Handle mark as paid
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_paid') {
    $fin->markAsPaid((int)$_POST['id']);
    $_SESSION['flash'] = ['type' => 'success', 'message' => 'Transaction marked as paid.'];
    header('Location: ledger.php');
    exit;
}

$filters = [];
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($_GET['type'])) $filters['type'] = $_GET['type'];
    if (!empty($_GET['category'])) $filters['category'] = $_GET['category'];
    if (!empty($_GET['from'])) $filters['from'] = $_GET['from'];
    if (!empty($_GET['to'])) $filters['to'] = $_GET['to'];
    if (!empty($_GET['payment_status'])) $filters['payment_status'] = $_GET['payment_status'];
}

$transactions = $fin->getAll($filters);
$totals = $fin->getTotals();
$page_title = 'Ledger';
require_once 'inc/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card text-bg-success shadow-sm">
            <div class="card-body">
                <h6>Total Credit (Inflows)</h6>
                <h3><?= formatMoney($totals['total_credit']) ?></h3>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card text-bg-warning shadow-sm">
            <div class="card-body">
                <h6>Total Debit (Outflows)</h6>
                <h3><?= formatMoney($totals['total_debit']) ?></h3>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card text-bg-<?= $totals['balance'] >= 0 ? 'info' : 'danger' ?> shadow-sm">
            <div class="card-body">
                <h6>Net Balance</h6>
                <h3><?= formatMoney($totals['balance']) ?></h3>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header">Filter Transactions</div>
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small mb-1">Type</label>
                <select name="type" class="form-select">
                    <option value="">All</option>
                    <option value="credit" <?= ($_GET['type'] ?? '') == 'credit' ? 'selected' : '' ?>>Credit</option>
                    <option value="debit" <?= ($_GET['type'] ?? '') == 'debit' ? 'selected' : '' ?>>Debit</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Category</label>
                <select name="category" class="form-select">
                    <option value="">All</option>
                    <?php
                    $cats = ['sale', 'purchase', 'payment_received', 'payment_made', 'expense', 'adjustment'];
                    foreach ($cats as $c):
                    ?>
                        <option value="<?= $c ?>" <?= ($_GET['category'] ?? '') == $c ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $c)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Payment</label>
                <select name="payment_status" class="form-select">
                    <option value="">All</option>
                    <option value="paid" <?= ($_GET['payment_status'] ?? '') == 'paid' ? 'selected' : '' ?>>Paid</option>
                    <option value="unpaid" <?= ($_GET['payment_status'] ?? '') == 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">From</label>
                <input type="date" name="from" class="form-control" value="<?= $_GET['from'] ?? '' ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">To</label>
                <input type="date" name="to" class="form-control" value="<?= $_GET['to'] ?? '' ?>">
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary w-100">Filter</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Transaction Ledger</span>
        <a href="transaction.php" class="btn btn-primary btn-sm">+ New Sale</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Date</th><th>Type</th><th>Category</th><th>Amount</th><th>Description</th><th>Tech Notes</th><th>Party</th><th>Reference</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php if (empty($transactions)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-3">No transactions found</td></tr>
                    <?php else: foreach ($transactions as $t):
                        $isUnpaid = ($t['payment_status'] ?? 'paid') === 'unpaid';
                    ?>
                    <tr class="<?= $isUnpaid ? 'table-warning' : '' ?>">
                        <td><?= formatDate($t['transaction_date']) ?></td>
                        <td><span class="badge bg-<?= $t['type'] == 'credit' ? 'success' : 'warning' ?>"><?= ucfirst($t['type']) ?></span></td>
                        <td><?= ucfirst(str_replace('_', ' ', $t['category'])) ?></td>
                        <td><strong><?= formatMoney($t['amount']) ?></strong></td>
                        <td><?= htmlspecialchars($t['description'] ?? '') ?></td>
                        <td><?= htmlspecialchars($t['technical_notes'] ?? '') ?: '<span class="text-muted">--</span>' ?></td>
                        <td><?= htmlspecialchars($t['party_type'] ?? '') ?></td>
                        <td><?= htmlspecialchars($t['reference'] ?? '') ?></td>
                        <td>
                            <?php if ($isUnpaid): ?>
                                <span class="badge bg-danger">UNPAID</span>
                            <?php else: ?>
                                <span class="badge bg-success">PAID</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($isUnpaid): ?>
                                <form method="post" style="display:inline" onsubmit="return confirm('Mark this transaction as paid?')">
                                    <input type="hidden" name="action" value="mark_paid">
                                    <input type="hidden" name="id" value="<?= $t['id'] ?>">
                                    <button class="btn btn-sm btn-success"><small>Pay</small></button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted"><small>--</small></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <td colspan="4"><strong>Totals</strong></td>
                        <td colspan="6">
                            Credit: <?= formatMoney($totals['total_credit']) ?> |
                            Debit: <?= formatMoney($totals['total_debit']) ?> |
                            Balance: <strong><?= formatMoney($totals['balance']) ?></strong>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
<?php require_once 'inc/footer.php'; ?>
