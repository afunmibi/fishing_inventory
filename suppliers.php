<?php
require_once 'config.php';
requireLogin();
require_once 'models/Supplier.php';
require_once 'models/FinanceTransaction.php';

$supp = new Supplier();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $supp->create($_POST);
            flash('success', 'Supplier added to directory.');
        } elseif ($action === 'update') {
            $supp->save((int)$_POST['id'], $_POST);
            flash('success', 'Supplier profile updated.');
        } elseif ($action === 'delete') {
            requireAdmin('suppliers.php');
            $supp->remove((int)$_POST['id']);
            flash('success', 'Supplier removed.');
        } elseif ($action === 'make_payout') {
            $fin = new FinanceTransaction();
            $supplier = $supp->getById((int)$_POST['id']);
            $fin->recordManualEntry([
                'category' => 'payment_made',
                'amount' => (float)$_POST['amount'],
                'party_type' => 'supplier',
                'party_id' => (int)$_POST['id'],
                'description' => 'Payout made to ' . ($supplier['name'] ?? 'Supplier'),
                'reference' => trim($_POST['reference'] ?? ''),
                'payment_status' => 'paid',
                'transaction_date' => $_POST['transaction_date'] ?? date('Y-m-d'),
                'created_by' => $_SESSION['user_id']
            ]);
            flash('success', 'Supplier payout recorded and balance updated.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    header('Location: suppliers.php');
    exit;
}

$suppliers = $supp->getAll();
$totalPayable = array_sum(array_map(fn($s) => max(0, (float)$s['balance']), $suppliers));
$owedCount = count(array_filter($suppliers, fn($s) => (float)$s['balance'] > 0));

$page_title = 'Suppliers';
$page_subtitle = 'Manage fish farms, trawlers, cold-storage vendors, and payables';
require_once 'inc/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-md-4">
        <div class="kpi-card" style="--kpi-accent:#6366f1;--kpi-icon-bg:#e0e7ff;">
            <div class="kpi-top">
                <span class="kpi-label">Active Suppliers</span>
                <span class="kpi-icon"><?= icon('truck', 19) ?></span>
            </div>
            <div class="kpi-value"><?= count($suppliers) ?></div>
            <div class="kpi-meta">Farms, trawlers &amp; importers</div>
        </div>
    </div>
    <div class="col-sm-6 col-md-4">
        <div class="kpi-card" style="--kpi-accent:<?= $totalPayable > 0 ? '#f59e0b' : '#10b981' ?>;--kpi-icon-bg:<?= $totalPayable > 0 ? '#fef3c7' : '#d1fae5' ?>;">
            <div class="kpi-top">
                <span class="kpi-label">Outstanding Payables</span>
                <span class="kpi-icon"><?= icon('wallet', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($totalPayable) ?></div>
            <div class="kpi-meta"><?= $owedCount ?> <?= $owedCount === 1 ? 'supplier' : 'suppliers' ?> awaiting settlement</div>
        </div>
    </div>
</div>

<div class="fc-card">
    <div class="fc-card-header">
        <div>
            <h2 class="fc-card-title">Supplier Directory (<span id="supp-count"><?= count($suppliers) ?></span>)</h2>
            <p class="fc-card-subtitle">Track sourcing partners and settle credit shipments</p>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createSupplierModal">
            <?= icon('plus', 15) ?> Add Supplier
        </button>
    </div>

    <div class="toolbar-bar">
        <div class="search-input-wrap">
            <?= icon('search', 16) ?>
            <input type="text" id="supp-search" class="form-control" placeholder="Search supplier name, phone, email, or address...">
        </div>
    </div>

    <div class="table-responsive">
        <table class="fc-table">
            <thead>
                <tr>
                    <th>Supplier</th>
                    <th>Contact</th>
                    <th>Address</th>
                    <th class="num-col">Balance Payable</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($suppliers as $s):
                    $bal = (float)$s['balance'];
                ?>
                <tr class="supp-row">
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="entity-avatar supplier"><?= e(initials($s['name'])) ?></span>
                            <div>
                                <div class="fw-bold text-dark"><?= e($s['name']) ?></div>
                                <small class="text-muted">ID #<?= (int)$s['id'] ?></small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div><?= e($s['phone'] ?: '—') ?></div>
                        <?php if (!empty($s['email'])): ?>
                            <small class="text-muted"><?= e($s['email']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-muted small"><?= e($s['address'] ?: '—') ?></td>
                    <td class="num-col">
                        <span class="fc-badge <?= $bal > 0 ? 'fc-badge-warning' : 'fc-badge-success' ?>">
                            <?= $bal > 0 ? formatMoney($bal) : 'Settled' ?>
                        </span>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($bal > 0): ?>
                            <button
                                type="button"
                                class="btn btn-sm btn-primary py-1 px-2 pay-supp-btn"
                                style="font-size:.75rem;"
                                data-bs-toggle="modal"
                                data-bs-target="#paySupplierModal"
                                data-id="<?= (int)$s['id'] ?>"
                                data-name="<?= e($s['name']) ?>"
                                data-balance="<?= $bal ?>"
                            >
                                <?= icon('check', 13) ?> Record Payout
                            </button>
                        <?php endif; ?>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary btn-icon-sm edit-supp-btn"
                            title="Edit supplier"
                            data-bs-toggle="modal"
                            data-bs-target="#editSupplierModal"
                            data-id="<?= (int)$s['id'] ?>"
                            data-name="<?= e($s['name']) ?>"
                            data-phone="<?= e($s['phone'] ?? '') ?>"
                            data-email="<?= e($s['email'] ?? '') ?>"
                            data-address="<?= e($s['address'] ?? '') ?>"
                        >
                            <?= icon('edit', 14) ?>
                        </button>
                        <?php if (isAdmin()): ?>
                        <form method="post" class="d-inline" onsubmit="return confirm('Delete supplier <?= e($s['name']) ?>?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger btn-icon-sm" title="Delete supplier">
                                <?= icon('trash', 14) ?>
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr id="supp-empty" style="<?= empty($suppliers) ? '' : 'display:none;' ?>">
                    <td colspan="5">
                        <div class="empty-state">
                            <div class="empty-state-icon"><?= icon('truck', 24) ?></div>
                            <div class="fw-semibold text-dark">No suppliers found</div>
                            <small>Add fish farms, trawlers, or cold-chain wholesalers to track shipments.</small>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Modal -->
<div class="modal fade" id="createSupplierModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Add Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Supplier / Farm Name *</label><input type="text" name="name" class="form-control" required></div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div>
                </div>
                <div><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Supplier</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editSupplierModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit-supp-id">
            <div class="modal-header">
                <h5 class="modal-title">Edit Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Supplier / Farm Name *</label><input type="text" name="name" id="edit-supp-name" class="form-control" required></div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">Phone</label><input type="text" name="phone" id="edit-supp-phone" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" id="edit-supp-email" class="form-control"></div>
                </div>
                <div><label class="form-label">Address</label><textarea name="address" id="edit-supp-address" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Supplier</button>
            </div>
        </form>
    </div>
</div>

<!-- Make Payout Modal -->
<div class="modal fade" id="paySupplierModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="make_payout">
            <input type="hidden" name="id" id="pay-supp-id">
            <div class="modal-header">
                <h5 class="modal-title">Record Supplier Payout</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Recording payout to <strong class="text-dark" id="pay-supp-name"></strong>.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Amount Paid (<?= CURRENCY ?>) *</label>
                        <input type="number" name="amount" id="pay-supp-amount" class="form-control" step="0.01" min="0.01" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Payment Date *</label>
                        <input type="date" name="transaction_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Reference (Transfer / Voucher #)</label>
                        <input type="text" name="reference" class="form-control" placeholder="Optional">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Confirm Payout</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    initTableFilter({
        searchInput: '#supp-search',
        rowSelector: '.supp-row',
        emptySelector: '#supp-empty',
        countSelector: '#supp-count'
    });

    document.querySelectorAll('.edit-supp-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit-supp-id').value = btn.dataset.id;
            document.getElementById('edit-supp-name').value = btn.dataset.name;
            document.getElementById('edit-supp-phone').value = btn.dataset.phone;
            document.getElementById('edit-supp-email').value = btn.dataset.email;
            document.getElementById('edit-supp-address').value = btn.dataset.address;
        });
    });

    document.querySelectorAll('.pay-supp-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('pay-supp-id').value = btn.dataset.id;
            document.getElementById('pay-supp-name').textContent = btn.dataset.name;
            document.getElementById('pay-supp-amount').value = btn.dataset.balance;
        });
    });
});
</script>

<?php require_once 'inc/footer.php'; ?>
