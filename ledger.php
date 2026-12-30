<?php
require_once 'config.php';
requireLogin();
require_once 'models/FinanceTransaction.php';
require_once 'models/Customer.php';
require_once 'models/Supplier.php';

$fin = new FinanceTransaction();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'mark_paid') {
            $fin->markAsPaid((int)$_POST['id']);
            flash('success', 'Transaction marked as paid and party balance updated.');
        } elseif ($action === 'record_entry') {
            $fin->recordManualEntry($_POST + ['created_by' => $_SESSION['user_id']]);
            flash('success', 'Financial entry recorded in the ledger.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    header('Location: ledger.php');
    exit;
}

$filters = [
    'type' => in_array($_GET['type'] ?? '', ['credit', 'debit'], true) ? $_GET['type'] : '',
    'category' => in_array($_GET['category'] ?? '', ['sale', 'purchase', 'payment_received', 'payment_made', 'expense', 'adjustment'], true) ? $_GET['category'] : '',
    'from' => valid_date($_GET['from'] ?? null, ''),
    'to' => valid_date($_GET['to'] ?? null, ''),
    'payment_status' => in_array($_GET['payment_status'] ?? '', ['paid', 'unpaid'], true) ? $_GET['payment_status'] : '',
    'search' => trim((string)($_GET['search'] ?? '')),
];

$transactions = $fin->getAll($filters);
$totals = $fin->getTotals();
$customers = (new Customer())->getAll();
$suppliers = (new Supplier())->getAll();

$filteredCredit = 0.0;
$filteredDebit = 0.0;
foreach ($transactions as $row) {
    if ($row['type'] === 'credit') $filteredCredit += (float)$row['amount'];
    else $filteredDebit += (float)$row['amount'];
}

$page_title = 'Financial Ledger';
$page_subtitle = 'Track fish sales, stock purchases, cold-room expenses, and receivables';
require_once 'inc/header.php';
?>

<!-- Summary KPIs -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#10b981;--kpi-icon-bg:#d1fae5;">
            <div class="kpi-top">
                <span class="kpi-label">Total Credit (Inflows)</span>
                <span class="kpi-icon"><?= icon('trend-up', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($totals['total_credit']) ?></div>
            <div class="kpi-meta">Today: <strong class="text-dark num"><?= formatMoney($totals['today_sales']) ?></strong></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#f59e0b;--kpi-icon-bg:#fef3c7;">
            <div class="kpi-top">
                <span class="kpi-label">Total Debit (Outflows)</span>
                <span class="kpi-icon"><?= icon('trend-down', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($totals['total_debit']) ?></div>
            <div class="kpi-meta">Purchases, expenses &amp; payouts</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#ef4444;--kpi-icon-bg:#fee2e2;">
            <div class="kpi-top">
                <span class="kpi-label">Unpaid Receivables</span>
                <span class="kpi-icon"><?= icon('clock', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($totals['unpaid_receivables']) ?></div>
            <div class="kpi-meta"><?= $totals['unpaid_count'] ?> open unpaid <?= $totals['unpaid_count'] === 1 ? 'invoice' : 'invoices' ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:<?= $totals['balance'] >= 0 ? '#0284c7' : '#ef4444' ?>;--kpi-icon-bg:<?= $totals['balance'] >= 0 ? '#e0f2fe' : '#fee2e2' ?>;">
            <div class="kpi-top">
                <span class="kpi-label">Net Balance</span>
                <span class="kpi-icon"><?= icon('wallet', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($totals['balance']) ?></div>
            <div class="kpi-meta">Overall inflows minus outflows</div>
        </div>
    </div>
</div>

<!-- Filter Card -->
<div class="fc-card mb-4">
    <div class="fc-card-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-control" placeholder="Description, ref, or party..." value="<?= e($filters['search']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label">Type</label>
                <select name="type" class="form-select">
                    <option value="">All Types</option>
                    <option value="credit" <?= $filters['type'] === 'credit' ? 'selected' : '' ?>>Credit (In)</option>
                    <option value="debit" <?= $filters['type'] === 'debit' ? 'selected' : '' ?>>Debit (Out)</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label">Category</label>
                <select name="category" class="form-select">
                    <option value="">All Categories</option>
                    <?php foreach (['sale', 'purchase', 'payment_received', 'payment_made', 'expense', 'adjustment'] as $c): ?>
                        <option value="<?= $c ?>" <?= $filters['category'] === $c ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $c)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label">Status</label>
                <select name="payment_status" class="form-select">
                    <option value="">All</option>
                    <option value="paid" <?= $filters['payment_status'] === 'paid' ? 'selected' : '' ?>>Paid</option>
                    <option value="unpaid" <?= $filters['payment_status'] === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label">From</label>
                <input type="date" name="from" class="form-control" value="<?= e($filters['from']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label">To</label>
                <input type="date" name="to" class="form-control" value="<?= e($filters['to']) ?>">
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1"><?= icon('filter', 14) ?> Filter</button>
                <a href="ledger.php" class="btn btn-outline-secondary" title="Reset filters">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Ledger Table -->
<div class="fc-card">
    <div class="fc-card-header">
        <div>
            <h2 class="fc-card-title">Transaction Ledger (<?= count($transactions) ?>)</h2>
            <p class="fc-card-subtitle">Unpaid entries are pinned to the top for rapid settlement</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#entryModal">
                <?= icon('plus', 15) ?> Record Expense / Payment
            </button>
            <a href="transaction.php" class="btn btn-primary btn-sm">
                <?= icon('pos', 15) ?> New POS Sale
            </a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="fc-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Category</th>
                    <th>Party</th>
                    <th>Description &amp; Notes</th>
                    <th>Ref</th>
                    <th>Status</th>
                    <th class="num-col text-end">Amount</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <div class="empty-state-icon"><?= icon('ledger', 24) ?></div>
                                <div class="fw-semibold text-dark">No matching ledger transactions</div>
                                <small>Adjust your filters or record a new sale or expense.</small>
                            </div>
                        </td>
                    </tr>
                <?php else: foreach ($transactions as $t):
                    $isUnpaid = ($t['payment_status'] ?? 'paid') === 'unpaid';
                ?>
                <tr class="<?= $isUnpaid ? 'row-unpaid' : '' ?>">
                    <td class="text-muted text-nowrap"><?= formatDate($t['transaction_date']) ?></td>
                    <td>
                        <span class="fc-badge <?= $t['type'] === 'credit' ? 'fc-badge-success' : 'fc-badge-warning' ?>">
                            <?= ucfirst($t['type']) ?>
                        </span>
                    </td>
                    <td class="text-nowrap"><?= ucfirst(str_replace('_', ' ', $t['category'])) ?></td>
                    <td>
                        <?php if (!empty($t['party_name'])): ?>
                            <div class="fw-semibold"><?= e($t['party_name']) ?></div>
                            <small class="text-muted text-capitalize"><?= e($t['party_type']) ?></small>
                        <?php else: ?>
                            <span class="text-muted text-capitalize"><?= e($t['party_type'] ?: 'Walk-in') ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div><?= e($t['description'] ?? '') ?></div>
                        <?php if (!empty($t['technical_notes'])): ?>
                            <small class="text-muted">Note: <?= e($t['technical_notes']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><code class="small"><?= e($t['reference'] ?: '—') ?></code></td>
                    <td>
                        <span class="fc-badge <?= $isUnpaid ? 'fc-badge-danger' : 'fc-badge-success' ?>">
                            <?= $isUnpaid ? 'Unpaid' : 'Paid' ?>
                        </span>
                    </td>
                    <td class="num-col text-end fw-bold"><?= formatMoney($t['amount']) ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($t['category'] === 'sale'): ?>
                            <a href="receipt.php?id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-secondary btn-icon-sm" title="Print Receipt">
                                <?= icon('receipt', 14) ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($isUnpaid): ?>
                            <form method="post" class="d-inline" onsubmit="return confirm('Mark this entry as PAID and update party balance?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_paid">
                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                <button class="btn btn-sm btn-success py-1 px-2" style="font-size:.75rem;">
                                    <?= icon('check', 13) ?> Mark Paid
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
            <tfoot>
                <tr style="background:#f8fafc;">
                    <td colspan="7" class="py-3 px-3 fw-semibold text-muted">
                        Filtered Summary &mdash;
                        Credits: <span class="text-success num"><?= formatMoney($filteredCredit) ?></span> &bull;
                        Debits: <span class="text-warning-emphasis num"><?= formatMoney($filteredDebit) ?></span>
                    </td>
                    <td colspan="2" class="py-3 px-3 text-end fw-bold num">
                        Net: <?= formatMoney($filteredCredit - $filteredDebit) ?>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Record Manual Entry Modal -->
<div class="modal fade" id="entryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="record_entry">
            <div class="modal-header">
                <h5 class="modal-title">Record Expense or Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Entry Category *</label>
                        <select name="category" id="entry-category" class="form-select" required>
                            <option value="expense">Operating Expense (Ice, Power, Fuel)</option>
                            <option value="payment_received">Customer Debt Payment (In)</option>
                            <option value="payment_made">Supplier Payout (Out)</option>
                            <option value="adjustment">Ledger Adjustment</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Amount (<?= CURRENCY ?>) *</label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0.01" required>
                    </div>
                    <div class="col-12 d-none" id="entry-customer-wrap">
                        <label class="form-label">Customer</label>
                        <select name="party_id" id="entry-customer" class="form-select" disabled>
                            <option value="">Select customer...</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?> (Owed: <?= formatMoney($c['balance']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 d-none" id="entry-supplier-wrap">
                        <label class="form-label">Supplier</label>
                        <select name="party_id" id="entry-supplier" class="form-select" disabled>
                            <option value="">Select supplier...</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?> (Bal: <?= formatMoney($s['balance']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <input type="hidden" name="party_type" id="entry-party-type" value="other">
                    <div class="col-12">
                        <label class="form-label">Description *</label>
                        <input type="text" name="description" class="form-control" placeholder="e.g. Cold room generator diesel / Ice blocks" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Reference</label>
                        <input type="text" name="reference" class="form-control" placeholder="Optional receipt #">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Date *</label>
                        <input type="date" name="transaction_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Entry</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var catSel = document.getElementById('entry-category');
    var custWrap = document.getElementById('entry-customer-wrap');
    var suppWrap = document.getElementById('entry-supplier-wrap');
    var custSel = document.getElementById('entry-customer');
    var suppSel = document.getElementById('entry-supplier');
    var partyType = document.getElementById('entry-party-type');

    function syncPartyField() {
        var val = catSel.value;
        custWrap.classList.add('d-none');
        suppWrap.classList.add('d-none');
        custSel.disabled = true;
        suppSel.disabled = true;
        partyType.value = 'other';

        if (val === 'payment_received') {
            custWrap.classList.remove('d-none');
            custSel.disabled = false;
            partyType.value = 'customer';
        } else if (val === 'payment_made') {
            suppWrap.classList.remove('d-none');
            suppSel.disabled = false;
            partyType.value = 'supplier';
        }
    }

    catSel.addEventListener('change', syncPartyField);
    syncPartyField();
});
</script>

<?php require_once 'inc/footer.php'; ?>
