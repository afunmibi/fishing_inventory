<?php
require_once 'config.php';
requireLogin();
require_once 'models/FinanceTransaction.php';
require_once 'models/Customer.php';
require_once 'models/Supplier.php';

$fin = new FinanceTransaction();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['created_by'] = $_SESSION['user_id'];

    $mysqli->begin_transaction();
    try {
        $party_type = 'other';
        $party_id = null;
        if (!empty($data['buyer_id'])) {
            $party_type = 'customer';
            $party_id = $data['buyer_id'];
            $cust = new Customer();
            $amount = $data['type'] === 'credit' ? $data['amount'] : -$data['amount'];
            $cust->updateBalance($data['buyer_id'], $amount);
        }
        if (!empty($data['seller_id'])) {
            $party_type = 'supplier';
            $party_id = $data['seller_id'];
            $supp = new Supplier();
            $amount = $data['type'] === 'debit' ? $data['amount'] : -$data['amount'];
            $supp->updateBalance($data['seller_id'], $amount);
        }

        $data['party_type'] = $party_type;
        $data['party_id'] = $party_id;
        $fin->create($data);
        $mysqli->commit();
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Transaction recorded.'];
        header('Location: ledger.php');
        exit;
    } catch (Throwable $e) {
        $mysqli->rollback();
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Transaction could not be recorded.'];
        header('Location: transaction.php');
        exit;
    }
}

$customers = (new Customer())->getAll();
$suppliers = (new Supplier())->getAll();
$page_title = 'Sales';
require_once 'inc/header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header">Record Financial Transaction</div>
            <div class="card-body py-2">
                <form method="post" class="row g-2">
                    <div class="col-6">
                        <select name="type" class="form-select form-select-sm" required>
                            <option value="">Type</option>
                            <option value="credit">Credit (In)</option>
                            <option value="debit">Debit (Out)</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <select name="category" class="form-select form-select-sm" required>
                            <option value="">Category</option>
                            <option value="sale">Sale</option>
                            <option value="purchase">Purchase</option>
                            <option value="payment_received">Payment Recv'd</option>
                            <option value="payment_made">Payment Made</option>
                            <option value="expense">Expense</option>
                            <option value="adjustment">Adjustment</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <input type="number" name="amount" class="form-control form-control-sm" step="0.01" min="0.01" placeholder="Amount (<?= CURRENCY ?>)" required>
                    </div>
                    <div class="col-6">
                        <select name="payment_status" class="form-select form-select-sm" required>
                            <option value="unpaid">Unpaid</option>
                            <option value="paid">Paid</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <input type="text" name="description" class="form-control form-control-sm" placeholder="Description" required>
                    </div>
                    <div class="col-12">
                        <textarea name="technical_notes" class="form-control form-control-sm" rows="1" placeholder="Technical notes (part payment, installments, etc.)"></textarea>
                    </div>
                    <div class="col-6">
                        <select name="buyer_id" class="form-select form-select-sm">
                            <option value="">Buyer (Customer)</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <select name="seller_id" class="form-select form-select-sm">
                            <option value="">Seller (Supplier)</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <input type="text" name="reference" class="form-control form-control-sm" placeholder="Reference">
                    </div>
                    <div class="col-6">
                        <input type="date" name="transaction_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary btn-sm w-100">Record Transaction</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require_once 'inc/footer.php'; ?>
