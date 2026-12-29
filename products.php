<?php
require_once 'config.php';
requireLogin();
require_once 'models/Product.php';
require_once 'models/Category.php';

$prod = new Product();
$cat = new Category();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $prod->create($_POST);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Product created.'];
    } elseif ($action === 'update') {
        $prod->save($_POST['id'], $_POST);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Product updated.'];
    } elseif ($action === 'delete') {
        $prod->remove($_POST['id']);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Product deleted.'];
    }
    header('Location: products.php');
    exit;
}

$products = $prod->getAll();
$categories = $cat->getAll();
$editProd = isset($_GET['edit']) ? $prod->getById((int)$_GET['edit']) : null;
$page_title = 'Products';
require_once 'inc/header.php';
?>
<div class="card shadow-sm mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Products (Fish Varieties)</span>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#productModal">+ New Product</button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr>                <th>#</th><th>Name</th><th>Category</th><th>Cost Price</th><th>Selling Price</th><th>Stock</th><th>Unit</th><th>Reorder</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($products as $p): ?>
                    <tr>
                        <td><?= $p['id'] ?></td>
                        <td><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                        <td><?= htmlspecialchars($p['category_name'] ?? '') ?></td>
                        <td><?= formatMoney($p['cost_price']) ?></td>
                        <td><?= formatMoney($p['selling_price']) ?></td>
                        <td><?= $p['stock_quantity'] ?></td>
                        <td><?= $p['unit'] ?></td>
                        <td><?= $p['reorder_level'] ?></td>
                        <td>
                            <?php if ($p['stock_quantity'] <= $p['reorder_level'] && $p['reorder_level'] > 0): ?>
                                <span class="badge bg-danger">Low</span>
                            <?php else: ?>
                                <span class="badge bg-success">OK</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="?edit=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                            <form method="post" style="display:inline" onsubmit="return confirm('Delete?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $p['id'] ?>">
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

<!-- Create Modal -->
<div class="modal fade" id="productModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <div class="modal-header"><h5>New Product</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="create">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Name</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Category</label>
                        <select name="category_id" class="form-select" required>
                            <option value="">Select category</option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"></textarea>
                </div>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Cost Price (<?= CURRENCY ?>)</label>
                        <input type="number" name="cost_price" class="form-control" step="0.01" min="0" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Selling Price (<?= CURRENCY ?>)</label>
                        <input type="number" name="selling_price" class="form-control" step="0.01" min="0" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Initial Stock</label>
                        <input type="number" name="stock_quantity" class="form-control" step="0.01" min="0" value="0" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-2 mb-3">
                        <label class="form-label">Unit</label>
                        <select name="unit" class="form-select">
                            <option value="kg">kg</option>
                            <option value="pcs">pcs</option>
                            <option value="dozen">dozen</option>
                            <option value="crate">crate</option>
                        </select>
                    </div>
                    <div class="col-md-2 mb-3">
                        <label class="form-label">Reorder Level</label>
                        <input type="number" name="reorder_level" class="form-control" step="0.01" min="0" value="0">
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>

<?php if ($editProd): ?>
<div class="modal fade show" id="editModal" tabindex="-1" style="display:block">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <div class="modal-header"><h5>Edit Product</h5><a href="products.php" class="btn-close"></a></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= $editProd['id'] ?>">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Name</label>
                        <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editProd['name']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Category</label>
                        <select name="category_id" class="form-select" required>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= $c['id'] == $editProd['category_id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($editProd['description'] ?? '') ?></textarea>
                </div>
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Cost Price (<?= CURRENCY ?>)</label>
                        <input type="number" name="cost_price" class="form-control" step="0.01" min="0" value="<?= $editProd['cost_price'] ?>" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Selling Price (<?= CURRENCY ?>)</label>
                        <input type="number" name="selling_price" class="form-control" step="0.01" min="0" value="<?= $editProd['selling_price'] ?>" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Stock Quantity</label>
                        <input type="number" name="stock_quantity" class="form-control" step="0.01" min="0" value="<?= $editProd['stock_quantity'] ?>" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-2 mb-3">
                        <label class="form-label">Unit</label>
                        <select name="unit" class="form-select">
                            <option value="kg" <?= $editProd['unit'] == 'kg' ? 'selected' : '' ?>>kg</option>
                            <option value="pcs" <?= $editProd['unit'] == 'pcs' ? 'selected' : '' ?>>pcs</option>
                            <option value="dozen" <?= $editProd['unit'] == 'dozen' ? 'selected' : '' ?>>dozen</option>
                            <option value="crate" <?= $editProd['unit'] == 'crate' ? 'selected' : '' ?>>crate</option>
                        </select>
                    </div>
                    <div class="col-md-2 mb-3">
                        <label class="form-label">Reorder Level</label>
                        <input type="number" name="reorder_level" class="form-control" step="0.01" min="0" value="<?= $editProd['reorder_level'] ?>">
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Update</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require_once 'inc/footer.php'; ?>
