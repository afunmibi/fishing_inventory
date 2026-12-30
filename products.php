<?php
require_once 'config.php';
requireLogin();
require_once 'models/Product.php';
require_once 'models/Category.php';

$prod = new Product();
$cat = new Category();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $prod->create($_POST);
            flash('success', 'Fish product added to inventory.');
        } elseif ($action === 'update') {
            $prod->save((int)$_POST['id'], $_POST);
            flash('success', 'Product details updated.');
        } elseif ($action === 'delete') {
            requireAdmin('products.php');
            $prod->remove((int)$_POST['id']);
            flash('success', 'Product removed from catalog.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }
    header('Location: products.php');
    exit;
}

$products = $prod->getAll();
$categories = $cat->getAll();
$stats = $prod->getInventoryStats();

$page_title = 'Fish Inventory';
$page_subtitle = 'Manage fish varieties, pricing margins, and cold-room stock levels';
require_once 'inc/header.php';
?>

<!-- Summary KPIs -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#0284c7;--kpi-icon-bg:#e0f2fe;">
            <div class="kpi-top">
                <span class="kpi-label">Fish Varieties</span>
                <span class="kpi-icon"><?= icon('fish', 19) ?></span>
            </div>
            <div class="kpi-value"><?= $stats['total_products'] ?></div>
            <div class="kpi-meta"><?= formatQty($stats['total_units']) ?> total units on hand</div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#10b981;--kpi-icon-bg:#d1fae5;">
            <div class="kpi-top">
                <span class="kpi-label">Retail Stock Value</span>
                <span class="kpi-icon"><?= icon('wallet', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($stats['retail_value']) ?></div>
            <div class="kpi-meta">Cost basis: <strong class="text-dark num"><?= formatMoney($stats['cost_value']) ?></strong></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:#6366f1;--kpi-icon-bg:#e0e7ff;">
            <div class="kpi-top">
                <span class="kpi-label">Projected Gross Profit</span>
                <span class="kpi-icon"><?= icon('trend-up', 19) ?></span>
            </div>
            <div class="kpi-value"><?= formatMoney($stats['estimated_profit']) ?></div>
            <div class="kpi-meta"><span class="fc-badge fc-badge-success"><?= number_format($stats['margin_pct'], 1) ?>% avg margin</span></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="kpi-card" style="--kpi-accent:<?= $stats['low_stock_count'] > 0 ? '#ef4444' : '#10b981' ?>;--kpi-icon-bg:<?= $stats['low_stock_count'] > 0 ? '#fee2e2' : '#d1fae5' ?>;">
            <div class="kpi-top">
                <span class="kpi-label">Stock Health Alerts</span>
                <span class="kpi-icon"><?= icon('alert', 19) ?></span>
            </div>
            <div class="kpi-value"><?= $stats['low_stock_count'] ?></div>
            <div class="kpi-meta"><?= $stats['out_of_stock_count'] ?> out of stock right now</div>
        </div>
    </div>
</div>

<div class="fc-card">
    <div class="fc-card-header">
        <div>
            <h2 class="fc-card-title">Fish Catalog (<span id="prod-count"><?= count($products) ?></span>)</h2>
            <p class="fc-card-subtitle">Real-time pricing, profit margins, and reorder monitoring</p>
        </div>
        <div class="d-flex gap-2">
            <a href="stock.php" class="btn btn-outline-secondary btn-sm"><?= icon('arrows', 15) ?> Stock In/Out</a>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createProductModal">
                <?= icon('plus', 15) ?> New Fish Variety
            </button>
        </div>
    </div>

    <div class="toolbar-bar">
        <div class="search-input-wrap">
            <?= icon('search', 16) ?>
            <input type="text" id="prod-search" class="form-control" placeholder="Search fish name or description...">
        </div>
        <select id="prod-cat-filter" class="form-select" style="width:auto;min-width:170px;">
            <option value="">All Categories</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="prod-status-filter" class="form-select" style="width:auto;min-width:150px;">
            <option value="">All Stock States</option>
            <option value="ok">Healthy</option>
            <option value="low">Low Stock</option>
            <option value="out">Out of Stock</option>
        </select>
    </div>

    <div class="table-responsive">
        <table class="fc-table">
            <thead>
                <tr>
                    <th>Fish Variety</th>
                    <th>Category</th>
                    <th class="num-col">Cost</th>
                    <th class="num-col">Selling Price</th>
                    <th class="num-col">Margin</th>
                    <th class="num-col">Stock Level</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $p):
                    $cost = (float)$p['cost_price'];
                    $sell = (float)$p['selling_price'];
                    $marginPct = $sell > 0 ? (($sell - $cost) / $sell) * 100 : 0;
                    $stock = (float)$p['stock_quantity'];
                    $reorder = (float)$p['reorder_level'];

                    if ($stock <= 0) {
                        $statusKey = 'out';
                        $statusLabel = 'Out of Stock';
                        $statusClass = 'fc-badge-danger';
                        $meterColor = '#ef4444';
                        $meterPct = 0;
                    } elseif ($reorder > 0 && $stock <= $reorder) {
                        $statusKey = 'low';
                        $statusLabel = 'Low Stock';
                        $statusClass = 'fc-badge-warning';
                        $meterColor = '#f59e0b';
                        $meterPct = min(100, max(12, ($stock / max(1, $reorder * 2)) * 100));
                    } else {
                        $statusKey = 'ok';
                        $statusLabel = 'Healthy';
                        $statusClass = 'fc-badge-success';
                        $meterColor = '#10b981';
                        $meterPct = $reorder > 0 ? min(100, ($stock / ($reorder * 3)) * 100) : 100;
                    }
                ?>
                <tr class="prod-row" data-cat="<?= (int)$p['category_id'] ?>" data-status="<?= $statusKey ?>">
                    <td>
                        <div class="fw-bold text-dark"><?= e($p['name']) ?></div>
                        <?php if (!empty($p['description'])): ?>
                            <small class="text-muted"><?= e($p['description']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><span class="fc-badge fc-badge-info"><?= e($p['category_name'] ?? 'Uncategorized') ?></span></td>
                    <td class="num-col text-muted"><?= formatMoney($cost) ?></td>
                    <td class="num-col fw-bold"><?= formatMoney($sell) ?> <small class="fw-normal text-muted">/<?= e($p['unit']) ?></small></td>
                    <td class="num-col">
                        <span class="fc-badge <?= $marginPct >= 15 ? 'fc-badge-success' : ($marginPct > 0 ? 'fc-badge-neutral' : 'fc-badge-danger') ?>">
                            <?= number_format($marginPct, 1) ?>%
                        </span>
                    </td>
                    <td class="num-col">
                        <div class="fw-semibold"><?= formatQty($stock, $p['unit']) ?></div>
                        <div class="stock-meter" title="Reorder at <?= formatQty($reorder, $p['unit']) ?>">
                            <div class="stock-meter-fill" style="width:<?= round($meterPct) ?>%;background:<?= $meterColor ?>;"></div>
                        </div>
                    </td>
                    <td><span class="fc-badge <?= $statusClass ?>"><?= $statusLabel ?></span></td>
                    <td class="text-end text-nowrap">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary btn-icon-sm edit-prod-btn"
                            title="Edit product"
                            data-bs-toggle="modal"
                            data-bs-target="#editProductModal"
                            data-id="<?= (int)$p['id'] ?>"
                            data-name="<?= e($p['name']) ?>"
                            data-category="<?= (int)$p['category_id'] ?>"
                            data-description="<?= e($p['description'] ?? '') ?>"
                            data-cost="<?= $cost ?>"
                            data-selling="<?= $sell ?>"
                            data-stock="<?= $stock ?>"
                            data-unit="<?= e($p['unit']) ?>"
                            data-reorder="<?= $reorder ?>"
                        >
                            <?= icon('edit', 14) ?>
                        </button>
                        <?php if (isAdmin()): ?>
                        <form method="post" class="d-inline" onsubmit="return confirm('Delete <?= e($p['name']) ?>? This cannot be undone.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger btn-icon-sm" title="Delete product">
                                <?= icon('trash', 14) ?>
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr id="prod-empty" style="<?= empty($products) ? '' : 'display:none;' ?>">
                    <td colspan="8">
                        <div class="empty-state">
                            <div class="empty-state-icon"><?= icon('fish', 24) ?></div>
                            <div class="fw-semibold text-dark">No matching fish varieties</div>
                            <small>Try adjusting your search or add a new fish variety.</small>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Modal -->
<div class="modal fade" id="createProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Add New Fish Variety</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Fish Name *</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. Atlantic Mackerel" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Category *</label>
                        <select name="category_id" class="form-select" required>
                            <option value="">Select category...</option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2" placeholder="Grade, cut, freshness, or packaging notes"></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Cost Price (<?= CURRENCY ?>) *</label>
                        <input type="number" name="cost_price" class="form-control" step="0.01" min="0" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Selling Price (<?= CURRENCY ?>) *</label>
                        <input type="number" name="selling_price" class="form-control" step="0.01" min="0" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Opening Stock *</label>
                        <input type="number" name="stock_quantity" class="form-control" step="0.01" min="0" value="0" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Unit of Measure</label>
                        <select name="unit" class="form-select">
                            <option value="kg">Kilogram (kg)</option>
                            <option value="pcs">Pieces (pcs)</option>
                            <option value="carton">Carton (carton)</option>
                            <option value="crate">Crate (crate)</option>
                            <option value="dozen">Dozen (dozen)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Low Stock Reorder Level</label>
                        <input type="number" name="reorder_level" class="form-control" step="0.01" min="0" value="10">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Product</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit-prod-id">
            <div class="modal-header">
                <h5 class="modal-title">Edit Fish Variety</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Fish Name *</label>
                        <input type="text" name="name" id="edit-prod-name" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Category *</label>
                        <select name="category_id" id="edit-prod-category" class="form-select" required>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Description</label>
                        <textarea name="description" id="edit-prod-description" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Cost Price (<?= CURRENCY ?>) *</label>
                        <input type="number" name="cost_price" id="edit-prod-cost" class="form-control" step="0.01" min="0" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Selling Price (<?= CURRENCY ?>) *</label>
                        <input type="number" name="selling_price" id="edit-prod-selling" class="form-control" step="0.01" min="0" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Stock Quantity *</label>
                        <input type="number" name="stock_quantity" id="edit-prod-stock" class="form-control" step="0.01" min="0" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Unit of Measure</label>
                        <select name="unit" id="edit-prod-unit" class="form-select">
                            <option value="kg">Kilogram (kg)</option>
                            <option value="pcs">Pieces (pcs)</option>
                            <option value="carton">Carton (carton)</option>
                            <option value="crate">Crate (crate)</option>
                            <option value="dozen">Dozen (dozen)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Low Stock Reorder Level</label>
                        <input type="number" name="reorder_level" id="edit-prod-reorder" class="form-control" step="0.01" min="0">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Product</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    initTableFilter({
        searchInput: '#prod-search',
        filters: [
            { selector: '#prod-cat-filter', attr: 'data-cat' },
            { selector: '#prod-status-filter', attr: 'data-status' }
        ],
        rowSelector: '.prod-row',
        emptySelector: '#prod-empty',
        countSelector: '#prod-count'
    });

    document.querySelectorAll('.edit-prod-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edit-prod-id').value = btn.dataset.id;
            document.getElementById('edit-prod-name').value = btn.dataset.name;
            document.getElementById('edit-prod-category').value = btn.dataset.category;
            document.getElementById('edit-prod-description').value = btn.dataset.description;
            document.getElementById('edit-prod-cost').value = btn.dataset.cost;
            document.getElementById('edit-prod-selling').value = btn.dataset.selling;
            document.getElementById('edit-prod-stock').value = btn.dataset.stock;
            document.getElementById('edit-prod-unit').value = btn.dataset.unit;
            document.getElementById('edit-prod-reorder').value = btn.dataset.reorder;
        });
    });
});
</script>

<?php require_once 'inc/footer.php'; ?>
