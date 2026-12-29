<?php
require_once 'config.php';
requireLogin();
require_once 'models/Category.php';

$cat = new Category();

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $cat->create($_POST['name'], $_POST['description']);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Category created.'];
    } elseif ($action === 'update') {
        $cat->save($_POST['id'], $_POST['name'], $_POST['description']);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Category updated.'];
    } elseif ($action === 'delete') {
        $cat->remove($_POST['id']);
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Category deleted.'];
    }
    header('Location: categories.php');
    exit;
}

$categories = $cat->getAll();
$editCat = isset($_GET['edit']) ? $cat->getById((int)$_GET['edit']) : null;
$page_title = 'Categories';
require_once 'inc/header.php';
?>
<div class="card shadow-sm mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Categories</span>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#categoryModal">+ New Category</button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>#</th><th>Name</th><th>Description</th><th>Products</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($categories as $c): ?>
                <tr>
                    <td><?= $c['id'] ?></td>
                    <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
                    <td><?= htmlspecialchars($c['description'] ?? '') ?></td>
                    <td><span class="badge bg-secondary"><?= $c['product_count'] ?></span></td>
                    <td>
                        <a href="?edit=<?= $c['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                        <form method="post" style="display:inline" onsubmit="return confirm('Delete this category?')">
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

<!-- Create Modal -->
<div class="modal fade" id="categoryModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <div class="modal-header"><h5>New Category</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="create">
                <div class="mb-3"><label class="form-label">Name</label><input type="text" name="name" class="form-control" required></div>
                <div class="mb-3"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="3"></textarea></div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<?php if ($editCat): ?>
<div class="modal fade show" id="editModal" tabindex="-1" style="display:block">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <div class="modal-header"><h5>Edit Category</h5><a href="categories.php" class="btn-close"></a></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= $editCat['id'] ?>">
                <div class="mb-3"><label class="form-label">Name</label><input type="text" name="name" class="form-control" value="<?= htmlspecialchars($editCat['name']) ?>" required></div>
                <div class="mb-3"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($editCat['description'] ?? '') ?></textarea></div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Update</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require_once 'inc/footer.php'; ?>
