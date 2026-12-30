<?php
require_once 'config.php';
requireLogin();
require_once 'models/Customer.php';
require_once 'models/FinanceTransaction.php';

$cust = new Customer();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $cust->create($_POST);
            flash('success', 'Customer added to directory.');
        } elseif ($action === 'update') {
            $cust->save((int)$_POST['id'], $_POST);
            flash('success', 'Customer profile updated.');
        } elseif ($action === 'delete') {
            requireAdmin('customers.php');
            $cust->remove((int)$_POST['id']);
            flash('success', 'Customer removed.');
        } elseif ($action === 'receive_payment') {
            $fin = new FinanceTransaction();
            $customer = $cust->getById((int)$_POST['id']);
            $fin->recordManualEntry([
                'category' => 'payment_received',
                'amount' => (float)$_POST['amount'],
                'party_type' => 'customer',
                'party_id' => (int)$_POST['id'],
                'description' => 'Payment received from ' . ($customer['name'] ?? 'Customer'),
                'reference' => trim($_POST['reference'] ?? ''),
                'payment_status' => 'paid',
                'transaction_date' => $_POST['transaction_date'] ?? date('Y-m-d'),
                'created_by' => $_SESSION['user_id']
            ]);
            flash('success', 'Customer payment recorded and balance updated.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    header('Location: customers.php');
    exit;
}

$customers = $cust->getAll();
$totalReceivable = array_sum(array_map(fn($c) => max(0, (float)$c['balance']), $customers));
$owingCount = count(array_filter($customers, fn($c) => (float)$c['balance'] > 0));

$page_title = 'Customers';
$page_subtitle = 'Manage wholesale & retail fish buyers and credit receivables';
require_once 'inc/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-md-4">
        <div class="kpi-card" style="--kpi-accent:#0284c7;--kpi-icon-bg:#e0f2fe;">
            <div class="kpi-top">
                <span class="kpi-label">Registered Customers</span>
                <span class="kpi-icon"><?= icon('users', 19) ?></span>
            </div>
            <div class="kpi-value"><?= count($customers) ?></div>
            <div class="kpi-meta">Wholesale &amp; repeat buyers</div>
        </div>
    </div>
    <div class="col-sm-6 col-md-4">
        <div class="kpi-card" style="--kpi-accent:<?= $totalReceivable > 0 ? '#f59e0b' : '#10b981' ?>;--kpi-icon-bg:<?= $totalReceivable > 0 ? '#fef3c7' : '#d1fae5' ?>;">
            <div class="kpi-top">
                <span class="kpi-label">Outstanding Receivables</span>
                <span class="kpi-icon"><?= icon('wallet', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($totalReceivable) ?></div>
            <div class="kpi-meta"><?= $owingCount ?> <?= $owingCount === 1 ? 'customer owes' : 'customers owe' ?> a balance</div>
        </div>
    </div>
</div>

<div class="fc-card">
    <div class="fc-card-header">
        <div>
            <h2 class="fc-card-title">Customer Directory (<span id="cust-count"><?= count($customers) ?></span>)</h2>
            <p class="fc-card-subtitle">Track contact details and settle credit balances</p>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createCustomerModal">
            <?= icon('plus', 15) ?> Add Customer
        </button>
    </div>

    <div class="toolbar-bar">
        <div class="search-input-wrap">
            <?= icon('search', 16) ?>
            <input type="text" id="cust-search" class="form-control" placeholder="Search customer name, phone, email, or address...">
        </div>
    </div>

    <div class="table-responsive">
        <table class="fc-table">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Contact</th>
                    <th>Address</th>
                    <th class="num-col">Balance Owed</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($customers as $c):
                    $bal = (float)$c['balance'];
                ?>
                <tr class="cust-row">
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="entity-avatar"><?= e(initials($c['name'])) ?></span>
                            <div>
                                <div class="fw-bold text-dark"><?= e($c['name']) ?></div>
                                <small class="text-muted">ID #<?= (int)$c['id'] ?></small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div><?= e($c['phone'] ?: '—') ?></div>
                        <?php if (!empty($c['email'])): ?>
                            <small class="text-muted"><?= e($c['email']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-muted small"><?= e($c['address'] ?: '—') ?></td>
                    <td class="num-col">
                        <span class="fc-badge <?= $bal > 0 ? 'fc-badge-warning' : 'fc-badge-success' ?>">
                            <?= $bal > 0 ? formatMoney($bal) : 'Settled' ?>
                        </span>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($bal > 0): ?>
                            <button
                                type="button"
                                class="btn btn-sm btn-success py-1 px-2 pay-cust-btn"
                                style="font-size:.75rem;"
                                data-bs-toggle="modal"
                                data-bs-target="#payCustomerModal"
                                data-id="<?= (int)$c['id'] ?>"
                                data-name="<?= e($c['name']) ?>"
                                data-balance="<?= $bal ?>"
                            >
                                <?= icon('check', 13) ?> Record Payment
                            </button>
                        <?php endif; ?>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary btn-icon-sm edit-cust-btn"
                            title="Edit customer"
                            data-bs-toggle="modal"
                            data-bs-target="#editCustomerModal"
                            data-id="<?= (int)$c['id'] ?>"
                            data-name="<?= e($c['name']) ?>"
                            data-phone="<?= e($c['phone'] ?? '') ?>"
                            data-email="<?= e($c['email'] ?? '') ?>"
                            data-address="<?= e($c['address'] ?? '') ?>"
                        >
                            <?= icon('edit', 14) ?>
                        </button>
                        <?php if (isAdmin()): ?>
                        <form method="post" class="d-inline" onsubmit="return confirm('Delete customer <?= e($c['name']) ?>?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger btn-icon-sm" title="Delete customer">
                                <?= icon('trash', 14) ?>
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr id="cust-empty" style="<?= empty($customers) ? '' : 'display:none;' ?>">
                    <td colspan="5">
                        <div class="empty-state">
                            <div class="empty-state-icon"><?= icon('users', 24) ?></div>
                            <div class="fw-semibold text-dark">No customers found</div>
                            <small>Add restaurants, hotels, or market retailers to track their orders and credit.</small>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Modal -->
<div class="modal fade" id="createCustomerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Add Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Full Name / Business *</label><input type="text" name="name" class="form-control" required></div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div>
                </div>
                <div><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Customer</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editCustomerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit-cust-id">
            <div class="modal-header">
                <h5 class="modal-title">Edit Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Full Name / Business *</label><input type="text" name="name" id="edit-cust-name" class="form-control" required></div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">Phone</label><input type="text" name="phone" id="edit-cust-phone" class="form-control"></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" id="edit-cust-email" class="form-control"></div>
                </div>
                <div><label class="form-label">Address</label><textarea name="address" id="edit-cust-address" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Customer</button>
            </div>
        </form>
    </div>
</div>

<!-- Receive Payment Modal -->
<div class="modal fade" id="payCustomerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="receive_payment">
            <input type="hidden" name="id" id="pay-cust-id">
            <div class="modal-header">
                <h5 class="modal-title">Record Customer Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Recording payment from <strong class="text-dark" id="pay-cust-name"></strong>.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Amount Received (<?= CURRENCY ?>) *</label>
                        <input type="number" name="amount" id="pay-cust-amount" class="form-control" step="0.01" min="0.01" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Payment Date *</label>
                        <input type="date" name="transaction_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Reference (Transfer / Receipt #)</label>
                        <input type="text" name="reference" class="form-control" placeholder="Optional">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Confirm Payment</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    initTableFilter({
        searchInput: '#cust-search',
        rowSelector: '.cust-row',
        emptySelector: '#cust-empty',
        countSelector: '#cust-count'
    });

    document.querySelectorAll('.edit-cust-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit-cust-id').value = btn.dataset.id;
            document.getElementById('edit-cust-name').value = btn.dataset.name;
            document.getElementById('edit-cust-phone').value = btn.dataset.phone;
            document.getElementById('edit-cust-email').value = btn.dataset.email;
            document.getElementById('edit-cust-address').value = btn.dataset.address;
        });
    });

    document.querySelectorAll('.pay-cust-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('pay-cust-id').value = btn.dataset.id;
            document.getElementById('pay-cust-name').textContent = btn.dataset.name;
            document.getElementById('pay-cust-amount').value = btn.dataset.balance;
        });
    });
});
</script>

<?php require_once 'inc/footer.php'; ?>
