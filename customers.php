<?php
require_once 'config.php';
requireLogin();
require_once 'models/Customer.php';

$cust = new Customer();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $cust->create($_POST);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Customer added.'];
    } elseif ($action === 'update') {
        $cust->save($_POST['id'], $_POST);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Customer updated.'];
    } elseif ($action === 'delete') {
        $cust->remove($_POST['id']);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Customer deleted.'];
    }
    header('Location: customers.php');
    exit;
}

$customers = $cust->getAll();
$editCust = isset($_GET['edit']) ? $cust->getById((int)$_GET['edit']) : null;
$page_title = 'Customers';
require_once 'inc/header.php';
?>
<div class="card shadow-sm mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Customers</span>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#customerModal">+ New Customer</button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>#</th><th>Name</th><th>Phone</th><th>Email</th><th>Balance</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($customers as $c): ?>
                    <tr>
                        <td><?= $c['id'] ?></td>
                        <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
                        <td><?= htmlspecialchars($c['phone'] ?? '') ?></td>
                        <td><?= htmlspecialchars($c['email'] ?? '') ?></td>
                        <td><span class="badge bg-<?= $c['balance'] > 0 ? 'warning' : 'secondary' ?>"><?= formatMoney($c['balance']) ?></span></td>
                        <td>
                            <a href="?edit=<?= $c['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                            <form method="post" style="display:inline" onsubmit="return confirm('Delete?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="customerModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <div class="modal-header"><h5>New Customer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="create">
                <div class="mb-3"><label class="form-label">Name</label><input type="text" name="name" class="form-control" required></div>
                <div class="mb-3"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control"></div>
                <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div>
                <div class="mb-3"><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>

<?php if ($editCust): ?>
<div class="modal fade show" id="editModal" tabindex="-1" style="display:block">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <div class="modal-header"><h5>Edit Customer</h5><a href="customers.php" class="btn-close"></a></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= $editCust['id'] ?>">
                <div class="mb-3"><label class="form-label">Name</label><input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editCust['name']) ?>" required></div>
                <div class="mb-3"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($editCust['phone'] ?? '') ?>"></div>
                <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= htmlspecialchars($editCust['email'] ?? '') ?>"></div>
                <div class="mb-3"><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2"><?= htmlspecialchars($editCust['address'] ?? '') ?></textarea></div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Update</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require_once 'inc/footer.php'; ?>
