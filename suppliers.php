<?php
require_once 'config.php';
requireLogin();
require_once 'models/Supplier.php';

$supp = new Supplier();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $supp->create($_POST);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Supplier added.'];
    } elseif ($action === 'update') {
        $supp->save($_POST['id'], $_POST);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Supplier updated.'];
    } elseif ($action === 'delete') {
        $supp->remove($_POST['id']);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Supplier deleted.'];
    }
    header('Location: suppliers.php');
    exit;
}

$suppliers = $supp->getAll();
$editSupp = isset($_GET['edit']) ? $supp->getById((int)$_GET['edit']) : null;
$page_title = 'Suppliers';
require_once 'inc/header.php';
?>
<div class="card shadow-sm mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Suppliers</span>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#supplierModal">+ New Supplier</button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>#</th><th>Name</th><th>Phone</th><th>Email</th><th>Balance</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($suppliers as $s): ?>
                    <tr>
                        <td><?= $s['id'] ?></td>
                        <td><strong><?= htmlspecialchars($s['name']) ?></strong></td>
                        <td><?= htmlspecialchars($s['phone'] ?? '') ?></td>
                        <td><?= htmlspecialchars($s['email'] ?? '') ?></td>
                        <td><span class="badge bg-<?= $s['balance'] > 0 ? 'warning' : 'secondary' ?>"><?= formatMoney($s['balance']) ?></span></td>
                        <td>
                            <a href="?edit=<?= $s['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                            <form method="post" style="display:inline" onsubmit="return confirm('Delete?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $s['id'] ?>">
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

<div class="modal fade" id="supplierModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <div class="modal-header"><h5>New Supplier</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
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

<?php if ($editSupp): ?>
<div class="modal fade show" id="editModal" tabindex="-1" style="display:block">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <div class="modal-header"><h5>Edit Supplier</h5><a href="suppliers.php" class="btn-close"></a></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= $editSupp['id'] ?>">
                <div class="mb-3"><label class="form-label">Name</label><input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editSupp['name']) ?>" required></div>
                <div class="mb-3"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($editSupp['phone'] ?? '') ?>"></div>
                <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= htmlspecialchars($editSupp['email'] ?? '') ?>"></div>
                <div class="mb-3"><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2"><?= htmlspecialchars($editSupp['address'] ?? '') ?></textarea></div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Update</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require_once 'inc/footer.php'; ?>
