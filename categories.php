<?php
require_once 'config.php';
requireLogin();
require_once 'models/Category.php';

$cat = new Category();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $cat->create(trim($_POST['name']), trim($_POST['description'] ?? ''));
            flash('success', 'Fish category created.');
        } elseif ($action === 'update') {
            $cat->save((int)$_POST['id'], trim($_POST['name']), trim($_POST['description'] ?? ''));
            flash('success', 'Category updated.');
        } elseif ($action === 'delete') {
            requireAdmin('categories.php');
            $cat->remove((int)$_POST['id']);
            flash('success', 'Category deleted.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    header('Location: categories.php');
    exit;
}

$categories = $cat->getAll();
$totalProducts = array_sum(array_map(fn($c) => (int)$c['product_count'], $categories));

$page_title = 'Fish Categories';
$page_subtitle = 'Organize fish varieties by sourcing, storage, and processing method';
require_once 'inc/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-md-4">
        <div class="kpi-card" style="--kpi-accent:#0284c7;--kpi-icon-bg:#e0f2fe;">
            <div class="kpi-top">
                <span class="kpi-label">Active Categories</span>
                <span class="kpi-icon"><?= icon('tag', 19) ?></span>
            </div>
            <div class="kpi-value"><?= count($categories) ?></div>
            <div class="kpi-meta">Fish product classifications</div>
        </div>
    </div>
    <div class="col-sm-6 col-md-4">
        <div class="kpi-card" style="--kpi-accent:#10b981;--kpi-icon-bg:#d1fae5;">
            <div class="kpi-top">
                <span class="kpi-label">Categorized Products</span>
                <span class="kpi-icon"><?= icon('fish', 19) ?></span>
            </div>
            <div class="kpi-value"><?= $totalProducts ?></div>
            <div class="kpi-meta">Assigned across all categories</div>
        </div>
    </div>
</div>

<div class="fc-card">
    <div class="fc-card-header">
        <div>
            <h2 class="fc-card-title">All Categories (<span id="cat-count"><?= count($categories) ?></span>)</h2>
            <p class="fc-card-subtitle">Used to group items in Inventory and filter tiles on the Fish POS</p>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createCategoryModal">
            <?= icon('plus', 15) ?> New Category
        </button>
    </div>

    <div class="toolbar-bar">
        <div class="search-input-wrap">
            <?= icon('search', 16) ?>
            <input type="text" id="cat-search" class="form-control" placeholder="Search categories...">
        </div>
    </div>

    <div class="table-responsive">
        <table class="fc-table">
            <thead>
                <tr>
                    <th>Category Name</th>
                    <th>Description</th>
                    <th class="num-col">Varieties</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $c): ?>
                <tr class="cat-row">
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="entity-avatar"><?= icon('tag', 16) ?></span>
                            <strong class="text-dark"><?= e($c['name']) ?></strong>
                        </div>
                    </td>
                    <td class="text-muted"><?= e($c['description'] ?: 'No description provided') ?></td>
                    <td class="num-col">
                        <span class="fc-badge fc-badge-info"><?= (int)$c['product_count'] ?> products</span>
                    </td>
                    <td class="text-end text-nowrap">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary btn-icon-sm edit-cat-btn"
                            title="Edit category"
                            data-bs-toggle="modal"
                            data-bs-target="#editCategoryModal"
                            data-id="<?= (int)$c['id'] ?>"
                            data-name="<?= e($c['name']) ?>"
                            data-description="<?= e($c['description'] ?? '') ?>"
                        >
                            <?= icon('edit', 14) ?>
                        </button>
                        <?php if (isAdmin()): ?>
                        <form method="post" class="d-inline" onsubmit="return confirm('Delete category <?= e($c['name']) ?>? Associated products will also be removed.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger btn-icon-sm" title="Delete category">
                                <?= icon('trash', 14) ?>
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr id="cat-empty" style="<?= empty($categories) ? '' : 'display:none;' ?>">
                    <td colspan="4">
                        <div class="empty-state">
                            <div class="fw-semibold text-dark">No categories found</div>
                            <small>Create categories like Freshwater, Saltwater, Smoked, or Shellfish.</small>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Modal -->
<div class="modal fade" id="createCategoryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">New Fish Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Category Name *</label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Frozen Saltwater" required>
                </div>
                <div>
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Brief note about sourcing or storage"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Category</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editCategoryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit-cat-id">
            <div class="modal-header">
                <h5 class="modal-title">Edit Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Category Name *</label>
                    <input type="text" name="name" id="edit-cat-name" class="form-control" required>
                </div>
                <div>
                    <label class="form-label">Description</label>
                    <textarea name="description" id="edit-cat-desc" class="form-control" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Category</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    initTableFilter({
        searchInput: '#cat-search',
        rowSelector: '.cat-row',
        emptySelector: '#cat-empty',
        countSelector: '#cat-count'
    });

    document.querySelectorAll('.edit-cat-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit-cat-id').value = btn.dataset.id;
            document.getElementById('edit-cat-name').value = btn.dataset.name;
            document.getElementById('edit-cat-desc').value = btn.dataset.description;
        });
    });
});
</script>

<?php require_once 'inc/footer.php'; ?>
