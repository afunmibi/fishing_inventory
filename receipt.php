<?php
require_once 'config.php';
requireLogin();
require_once 'models/FinanceTransaction.php';
require_once 'models/StockTransaction.php';

$receipt = null;

// Support reprinting any historical sale from Ledger via ?id=<financial_id>
if (!empty($_GET['id'])) {
    $finModel = new FinanceTransaction();
    $tx = $finModel->getById((int)$_GET['id']);
    if ($tx) {
        $stockModel = new StockTransaction();
        $lines = [];
        if (!empty($tx['reference'])) {
            $stockRows = $stockModel->getByReference($tx['reference'], $tx['transaction_date']);
            foreach ($stockRows as $sr) {
                $lines[] = [
                    'product_name' => $sr['product_name'] ?? 'Fish Item',
                    'unit' => $sr['product_unit'] ?? '',
                    'quantity' => (float)$sr['quantity'],
                    'unit_price' => (float)$sr['unit_price'],
                    'total' => (float)$sr['total_amount'],
                ];
            }
        }
        if (empty($lines)) {
            $lines[] = [
                'product_name' => $tx['description'] ?: 'Fish Sale',
                'unit' => '',
                'quantity' => 1,
                'unit_price' => (float)$tx['amount'],
                'total' => (float)$tx['amount'],
            ];
        }
        $receipt = [
            'financial_id' => $tx['id'],
            'customer' => $tx['party_name'] ?: 'Walk-in Customer',
            'payment_status' => $tx['payment_status'] ?? 'paid',
            'reference' => $tx['reference'] ?: 'REC-' . str_pad((string)$tx['id'], 6, '0', STR_PAD_LEFT),
            'notes' => $tx['technical_notes'] ?? '',
            'cashier' => $tx['created_by_name'] ?? 'Staff',
            'transaction_date' => $tx['transaction_date'],
            'lines' => $lines,
            'total' => (float)$tx['amount'],
            'created_at' => $tx['created_at'] ?? $tx['transaction_date'],
        ];
    }
} elseif (!empty($_SESSION['last_sale_receipt'])) {
    $receipt = $_SESSION['last_sale_receipt'];
}

if (!$receipt) {
    flash('danger', 'No receipt selected to display.');
    header('Location: transaction.php');
    exit;
}

$page_title = 'Sale Receipt';
$page_subtitle = 'Reference ' . $receipt['reference'];
require_once 'inc/header.php';
?>

<div class="receipt-toolbar no-print">
    <div class="d-flex gap-2">
        <a href="transaction.php" class="btn btn-outline-secondary btn-sm">
            <?= icon('pos', 15) ?> <span>New Sale</span>
        </a>
        <a href="ledger.php" class="btn btn-outline-secondary btn-sm">
            <?= icon('ledger', 15) ?> <span>Ledger</span>
        </a>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <div class="btn-group btn-group-sm" role="group" aria-label="Receipt layout">
            <button type="button" class="btn btn-outline-secondary active" id="mode-a4">A4 Invoice</button>
            <button type="button" class="btn btn-outline-secondary" id="mode-thermal">80mm Thermal</button>
        </div>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="window.print()">
            <?= icon('printer', 15) ?> <span>Print Receipt</span>
        </button>
    </div>
</div>

<article class="sales-receipt" id="printable-receipt">
    <header class="receipt-header">
        <div>
            <div class="receipt-brand-row">
                <span class="brand-mark" style="width:36px;height:36px;border-radius:9px;"><?= icon('fish', 20) ?></span>
                <div>
                    <p class="receipt-brand"><?= e(SITE_NAME) ?></p>
                    <small class="text-muted"><?= e(SITE_TAGLINE) ?></small>
                </div>
            </div>
        </div>
        <div class="receipt-number">
            <div class="fw-bold fs-6 num"><?= e($receipt['reference']) ?></div>
            <div class="small text-muted mb-1"><?= formatDate($receipt['transaction_date']) ?></div>
            <span class="receipt-stamp <?= $receipt['payment_status'] === 'paid' ? 'paid' : 'unpaid' ?>">
                <?= strtoupper($receipt['payment_status']) ?>
            </span>
        </div>
    </header>

    <div class="receipt-meta">
        <div>
            <small>Billed To</small>
            <strong><?= e($receipt['customer']) ?></strong>
        </div>
        <div>
            <small>Served By</small>
            <strong><?= e($receipt['cashier'] ?? ($_SESSION['full_name'] ?? 'Staff')) ?></strong>
        </div>
        <div>
            <small>Timestamp</small>
            <strong><?= e(date('M d, Y h:i A', strtotime($receipt['created_at']))) ?></strong>
        </div>
    </div>

    <table class="receipt-table">
        <thead>
            <tr>
                <th>Fish Variety</th>
                <th>Qty</th>
                <th>Unit Price</th>
                <th>Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($receipt['lines'] as $line): ?>
                <tr>
                    <td class="fw-semibold"><?= e($line['product_name']) ?></td>
                    <td class="num"><?= formatQty($line['quantity'], $line['unit'] ?? '') ?></td>
                    <td class="num"><?= formatMoney($line['unit_price']) ?></td>
                    <td class="num fw-semibold"><?= formatMoney($line['total']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="receipt-total">
        <span>Grand Total</span>
        <strong class="num"><?= formatMoney($receipt['total']) ?></strong>
    </div>

    <?php if (!empty($receipt['notes'])): ?>
        <div class="mt-3 p-2 rounded small" style="background:#f8fafc;border:1px solid #e2e8f0;">
            <strong class="text-dark">Notes:</strong> <?= e($receipt['notes']) ?>
        </div>
    <?php endif; ?>

    <footer class="receipt-footer">
        <p class="fw-semibold text-dark mb-1">Thank you for choosing <?= e(SITE_NAME) ?>!</p>
        <small>Freshly stored &bull; Quality guaranteed &bull; Keep refrigerated immediately after delivery.</small>
    </footer>
</article>

<script>
document.getElementById('mode-a4').addEventListener('click', function () {
    document.getElementById('printable-receipt').classList.remove('thermal-mode');
    this.classList.add('active');
    document.getElementById('mode-thermal').classList.remove('active');
});
document.getElementById('mode-thermal').addEventListener('click', function () {
    document.getElementById('printable-receipt').classList.add('thermal-mode');
    this.classList.add('active');
    document.getElementById('mode-a4').classList.remove('active');
});
</script>

<?php require_once 'inc/footer.php'; ?>
