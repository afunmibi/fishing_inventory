<?php
require_once 'config.php';
requireLogin();
require_once 'models/FinanceTransaction.php';
require_once 'models/Customer.php';
require_once 'models/Product.php';
require_once 'models/Category.php';

$fin = new FinanceTransaction();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $product_ids = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $customer_id = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $payment_status = ($_POST['payment_status'] ?? 'paid') === 'unpaid' ? 'unpaid' : 'paid';
    $reference = trim((string)($_POST['reference'] ?? ''));
    $notes = trim((string)($_POST['technical_notes'] ?? ''));
    $transaction_date = valid_date($_POST['transaction_date'] ?? null, date('Y-m-d'));
    $total = 0.0;
    $sale_lines = [];

    if ($payment_status === 'unpaid' && !$customer_id) {
        flash('danger', 'Please select a customer when recording an unpaid credit sale.');
        header('Location: transaction.php');
        exit;
    }

    $mysqli->begin_transaction();
    try {
        $product_model = new Product();
        foreach ($product_ids as $index => $product_id) {
            $quantity = (float)($quantities[$index] ?? 0);
            if ((int)$product_id <= 0 || $quantity <= 0) {
                continue;
            }

            $product = $product_model->getById((int)$product_id);
            if (!$product) {
                throw new RuntimeException('Selected fish variety was not found.');
            }
            if ((float)$product['stock_quantity'] < $quantity) {
                throw new RuntimeException('Insufficient stock for ' . $product['name'] . ' (only ' . formatQty($product['stock_quantity'], $product['unit']) . ' left).');
            }

            $line_total = $quantity * (float)$product['selling_price'];
            $total += $line_total;
            $sale_lines[] = [
                'product_id' => (int)$product['id'],
                'product_name' => $product['name'],
                'unit' => $product['unit'],
                'quantity' => $quantity,
                'unit_price' => (float)$product['selling_price'],
                'total' => $line_total
            ];
        }

        if (empty($sale_lines)) {
            throw new RuntimeException('Add at least one fish item to the cart.');
        }

        if ($reference === '') {
            $reference = 'POS-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        }

        $description = 'POS Sale: ' . implode(', ', array_map(function ($line) {
            return $line['product_name'] . ' (' . formatQty($line['quantity'], $line['unit']) . ')';
        }, $sale_lines));

        foreach ($sale_lines as $line) {
            $stmt = $mysqli->prepare("
                INSERT INTO stock_transactions
                (product_id, type, quantity, unit_price, total_amount, party_type, party_id, reference, notes, transaction_date, created_by)
                VALUES (?, 'out', ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $party_type = $customer_id ? 'customer' : 'none';
            $stmt->bind_param(
                'idddsisssi',
                $line['product_id'],
                $line['quantity'],
                $line['unit_price'],
                $line['total'],
                $party_type,
                $customer_id,
                $reference,
                $notes,
                $transaction_date,
                $_SESSION['user_id']
            );
            $stmt->execute();

            $stmt = $mysqli->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?");
            $stmt->bind_param('did', $line['quantity'], $line['product_id'], $line['quantity']);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                throw new RuntimeException('Stock changed before the sale could be completed.');
            }
        }

        $financial_id = $fin->create([
            'type' => 'credit',
            'category' => 'sale',
            'amount' => $total,
            'description' => $description,
            'party_type' => $customer_id ? 'customer' : 'other',
            'party_id' => $customer_id,
            'reference' => $reference,
            'payment_status' => $payment_status,
            'technical_notes' => $notes,
            'transaction_date' => $transaction_date,
            'created_by' => $_SESSION['user_id']
        ]);

        // Only increase customer debt balance when the sale is unpaid (credit)
        if ($customer_id && $payment_status === 'unpaid') {
            (new Customer())->updateBalance($customer_id, $total);
        }

        $mysqli->commit();

        $customerName = 'Walk-in Customer';
        if ($customer_id) {
            $cRow = (new Customer())->getById($customer_id);
            if ($cRow) {
                $customerName = $cRow['name'];
            }
        }

        flash('success', 'Sale ' . $reference . ' completed (' . formatMoney($total) . ').');
        $_SESSION['last_sale_receipt'] = [
            'financial_id' => $financial_id,
            'customer' => $customerName,
            'payment_status' => $payment_status,
            'reference' => $reference,
            'notes' => $notes,
            'cashier' => $_SESSION['full_name'] ?? 'Staff',
            'transaction_date' => $transaction_date,
            'lines' => $sale_lines,
            'total' => $total,
            'created_at' => date('Y-m-d H:i:s')
        ];
        header('Location: receipt.php');
        exit;
    } catch (Throwable $e) {
        $mysqli->rollback();
        flash('danger', $e->getMessage() ?: 'Sale could not be completed.');
        header('Location: transaction.php');
        exit;
    }
}

$customers = (new Customer())->getAll();
$products = (new Product())->getAll();
$categories = (new Category())->getAll();

$page_title = 'Fish Sales POS';
$page_subtitle = 'Tap fish varieties to build an order and print customer receipts';
require_once 'inc/header.php';
?>

<form method="post" id="pos-form" class="pos-shell">
    <?= csrf_field() ?>

    <!-- Left: Visual Fish Catalog -->
    <section class="pos-catalog-panel">
        <div class="toolbar-bar">
            <div class="search-input-wrap">
                <?= icon('search', 16) ?>
                <input type="text" id="pos-search" class="form-control" placeholder="Search tilapia, mackerel, prawns...">
            </div>
            <a href="ledger.php" class="btn btn-outline-secondary btn-sm">
                <?= icon('ledger', 15) ?>
                <span>Sales History</span>
            </a>
        </div>

        <div class="pos-category-pills" id="pos-category-pills">
            <button type="button" class="cat-pill active" data-cat="all">All Fish (<?= count($products) ?>)</button>
            <?php foreach ($categories as $cat): ?>
                <button type="button" class="cat-pill" data-cat="<?= (int)$cat['id'] ?>">
                    <?= e($cat['name']) ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="pos-product-grid" id="pos-product-grid">
            <?php if (empty($products)): ?>
                <div class="empty-state" style="grid-column:1/-1;">
                    <div class="empty-state-icon"><?= icon('fish', 24) ?></div>
                    <div class="fw-semibold text-dark mb-1">No fish products available</div>
                    <p class="small mb-3">Add fish varieties in Inventory before selling.</p>
                    <a href="products.php" class="btn btn-primary btn-sm">Add Products</a>
                </div>
            <?php else: foreach ($products as $p):
                $stock = (float)$p['stock_quantity'];
                $reorder = (float)$p['reorder_level'];
                $isOut = $stock <= 0;
                $isLow = !$isOut && $reorder > 0 && $stock <= $reorder;
            ?>
                <button
                    type="button"
                    class="pos-tile <?= $isOut ? 'out-of-stock' : '' ?>"
                    data-id="<?= (int)$p['id'] ?>"
                    data-cat="<?= (int)$p['category_id'] ?>"
                    data-name="<?= e($p['name']) ?>"
                    data-price="<?= (float)$p['selling_price'] ?>"
                    data-stock="<?= $stock ?>"
                    data-unit="<?= e($p['unit']) ?>"
                    <?= $isOut ? 'disabled' : '' ?>
                >
                    <span class="pos-tile-cart-badge d-none" data-cart-badge>0</span>
                    <div>
                        <div class="pos-tile-cat"><?= e($p['category_name'] ?? 'Fish') ?></div>
                        <div class="pos-tile-name"><?= e($p['name']) ?></div>
                    </div>
                    <div>
                        <div class="pos-tile-price num">
                            <?= formatMoney($p['selling_price']) ?> <small>/<?= e($p['unit']) ?></small>
                        </div>
                        <div class="pos-tile-footer">
                            <?php if ($isOut): ?>
                                <span class="fc-badge fc-badge-danger">Out of stock</span>
                            <?php elseif ($isLow): ?>
                                <span class="fc-badge fc-badge-warning">Low: <?= formatQty($stock, $p['unit']) ?></span>
                            <?php else: ?>
                                <span class="text-muted fw-semibold"><?= formatQty($stock, $p['unit']) ?> left</span>
                            <?php endif; ?>
                            <?php if (!$isOut): ?>
                                <span class="text-primary fw-bold">+ Add</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </button>
            <?php endforeach; endif; ?>
        </div>
    </section>

    <!-- Right: Sticky Register Cart -->
    <aside class="pos-register" id="pos-register-panel">
        <div class="pos-register-head">
            <h2><?= icon('cart', 17) ?> <span>Order Cart</span> <span class="badge bg-info text-dark rounded-pill ms-1" id="cart-count-badge">0</span></h2>
            <button type="button" id="clear-cart" class="btn btn-sm btn-link text-light text-decoration-none p-0 small" style="opacity:.8;">Clear</button>
        </div>

        <div class="pos-cart-items" id="pos-cart-items">
            <div class="empty-state py-4">
                <div class="empty-state-icon"><?= icon('cart', 22) ?></div>
                <div class="fw-semibold text-dark small">Cart is empty</div>
                <div class="small">Tap any fish tile on the left to add it to this sale.</div>
            </div>
        </div>

        <div class="pos-register-form">
            <div class="mb-2">
                <label for="customer-id" class="form-label">Customer</label>
                <select id="customer-id" name="customer_id" class="form-select form-select-sm">
                    <option value="">Walk-in Customer (Cash)</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int)$c['id'] ?>">
                            <?= e($c['name']) ?><?= (float)$c['balance'] > 0 ? ' — Bal: ' . formatMoney($c['balance']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-2">
                <label class="form-label">Payment Status</label>
                <div class="payment-toggle">
                    <label>
                        <input type="radio" name="payment_status" value="paid" checked>
                        <?= icon('check', 14) ?> Paid Now
                    </label>
                    <label>
                        <input type="radio" name="payment_status" value="unpaid">
                        <?= icon('clock', 14) ?> Unpaid / Credit
                    </label>
                </div>
                <div id="credit-warning" class="small text-warning-emphasis mt-1 d-none">
                    Select a registered customer above to put this order on credit.
                </div>
            </div>

            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label for="transaction-date" class="form-label">Sale Date</label>
                    <input id="transaction-date" type="date" name="transaction_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-6">
                    <label for="transaction-reference" class="form-label">Receipt Ref</label>
                    <input id="transaction-reference" type="text" name="reference" class="form-control form-control-sm" placeholder="Auto-generated">
                </div>
            </div>

            <div>
                <label for="technical-notes" class="form-label">Order Notes <span class="text-muted fw-normal">(Optional)</span></label>
                <input id="technical-notes" type="text" name="technical_notes" class="form-control form-control-sm" placeholder="Ice packed, delivery note, transfer ref...">
            </div>
        </div>

        <div class="pos-register-footer">
            <div class="pos-grand-total">
                <span>Total Due</span>
                <strong class="num" id="pos-total"><?= CURRENCY ?>0.00</strong>
            </div>
            <button type="submit" id="complete-sale" class="btn btn-primary w-100 py-2" disabled>
                <?= icon('receipt', 16) ?>
                <span>Complete Sale &amp; Print Receipt</span>
            </button>
        </div>
    </aside>

    <!-- Sticky Mobile / Tablet Cart Jump Bar -->
    <div class="pos-mobile-cart-bar no-print">
        <div>
            <div class="small" style="color:#94a3b8;"><span id="mobile-cart-count">0</span> items in cart</div>
            <strong class="fs-5 num" id="mobile-cart-total"><?= CURRENCY ?>0.00</strong>
        </div>
        <button type="button" class="btn btn-primary btn-sm px-3" onclick="document.getElementById('pos-register-panel').scrollIntoView({behavior:'smooth', block:'start'})">
            <?= icon('cart', 15) ?> Checkout
        </button>
    </div>
</form>

<script>
(function () {
    var currency = <?= json_encode(CURRENCY) ?>;
    var cart = [];
    var activeCat = 'all';

    var grid = document.getElementById('pos-product-grid');
    var cartEl = document.getElementById('pos-cart-items');
    var totalEl = document.getElementById('pos-total');
    var countBadge = document.getElementById('cart-count-badge');
    var submitBtn = document.getElementById('complete-sale');
    var searchInput = document.getElementById('pos-search');
    var customerSelect = document.getElementById('customer-id');
    var creditWarning = document.getElementById('credit-warning');
    var paymentRadios = document.querySelectorAll('input[name="payment_status"]');

    function fmtMoney(n) {
        return currency + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function fmtQty(n) {
        return parseFloat(Number(n).toFixed(2)).toString();
    }

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    function filterTiles() {
        var q = searchInput.value.trim().toLowerCase();
        var tiles = grid.querySelectorAll('.pos-tile');
        tiles.forEach(function (tile) {
            var catOk = activeCat === 'all' || tile.dataset.cat === activeCat;
            var nameOk = !q || tile.dataset.name.toLowerCase().indexOf(q) !== -1;
            tile.style.display = (catOk && nameOk) ? '' : 'none';
        });
    }

    function syncTileBadges() {
        var tiles = grid.querySelectorAll('.pos-tile');
        tiles.forEach(function (tile) {
            var item = cart.find(function (c) { return c.id === tile.dataset.id; });
            var badge = tile.querySelector('[data-cart-badge]');
            if (item) {
                tile.classList.add('in-cart');
                badge.textContent = fmtQty(item.qty) + ' ' + item.unit;
                badge.classList.remove('d-none');
            } else {
                tile.classList.remove('in-cart');
                badge.classList.add('d-none');
            }
        });
    }

    function checkSubmitState() {
        var isUnpaid = document.querySelector('input[name="payment_status"]:checked').value === 'unpaid';
        var needsCustomer = isUnpaid && !customerSelect.value;
        creditWarning.classList.toggle('d-none', !needsCustomer);
        submitBtn.disabled = cart.length === 0 || needsCustomer;
    }

    function renderCart() {
        if (!cart.length) {
            cartEl.innerHTML =
                '<div class="empty-state py-4">' +
                    '<div class="fw-semibold text-dark small mb-1">Cart is empty</div>' +
                    '<div class="small">Tap any fish tile on the left to add it to this sale.</div>' +
                '</div>';
        } else {
            cartEl.innerHTML = cart.map(function (item, idx) {
                var sub = item.qty * item.price;
                return '<div class="pos-cart-line">' +
                    '<div class="pos-cart-line-top">' +
                        '<div>' +
                            '<div class="fw-bold text-dark">' + esc(item.name) + '</div>' +
                            '<small class="text-muted num">' + fmtMoney(item.price) + '/' + esc(item.unit) + ' &bull; max ' + fmtQty(item.stock) + '</small>' +
                        '</div>' +
                        '<div class="text-end">' +
                            '<div class="fw-bold num text-dark">' + fmtMoney(sub) + '</div>' +
                            '<button type="button" class="btn btn-link btn-sm text-danger p-0 text-decoration-none remove-line" data-idx="' + idx + '" style="font-size:.72rem;">Remove</button>' +
                        '</div>' +
                    '</div>' +
                    '<div class="pos-cart-controls">' +
                        '<div class="qty-stepper">' +
                            '<button type="button" class="step-btn" data-idx="' + idx + '" data-delta="-0.5">−</button>' +
                            '<input type="number" class="qty-input num" data-idx="' + idx + '" value="' + fmtQty(item.qty) + '" min="0.01" max="' + item.stock + '" step="0.01">' +
                            '<button type="button" class="step-btn" data-idx="' + idx + '" data-delta="0.5">+</button>' +
                        '</div>' +
                        '<div class="quick-qty-chips">' +
                            '<button type="button" class="step-btn" data-idx="' + idx + '" data-delta="1">+1</button>' +
                            '<button type="button" class="step-btn" data-idx="' + idx + '" data-delta="2">+2</button>' +
                            '<button type="button" class="step-btn" data-idx="' + idx + '" data-delta="5">+5</button>' +
                        '</div>' +
                    '</div>' +
                    '<input type="hidden" name="product_id[]" value="' + item.id + '">' +
                    '<input type="hidden" name="quantity[]" value="' + item.qty + '">' +
                '</div>';
            }).join('');
        }

        var grandTotal = cart.reduce(function (sum, i) { return sum + (i.qty * i.price); }, 0);
        var formattedTotal = fmtMoney(grandTotal);
        totalEl.textContent = formattedTotal;
        countBadge.textContent = cart.length;
        var mobileCount = document.getElementById('mobile-cart-count');
        var mobileTotal = document.getElementById('mobile-cart-total');
        if (mobileCount) mobileCount.textContent = cart.length;
        if (mobileTotal) mobileTotal.textContent = formattedTotal;
        syncTileBadges();
        checkSubmitState();
    }

    function addProduct(tile) {
        var id = tile.dataset.id;
        var stock = parseFloat(tile.dataset.stock);
        var existing = cart.find(function (c) { return c.id === id; });

        if (existing) {
            if (existing.qty + 1 <= stock) {
                existing.qty = Math.round((existing.qty + 1) * 100) / 100;
            } else {
                existing.qty = stock;
            }
        } else {
            cart.push({
                id: id,
                name: tile.dataset.name,
                price: parseFloat(tile.dataset.price),
                stock: stock,
                unit: tile.dataset.unit,
                qty: Math.min(1, stock)
            });
        }
        renderCart();
    }

    grid.addEventListener('click', function (e) {
        var tile = e.target.closest('.pos-tile');
        if (!tile || tile.disabled) return;
        addProduct(tile);
    });

    document.getElementById('pos-category-pills').addEventListener('click', function (e) {
        var pill = e.target.closest('.cat-pill');
        if (!pill) return;
        document.querySelectorAll('.cat-pill').forEach(function (p) { p.classList.remove('active'); });
        pill.classList.add('active');
        activeCat = pill.dataset.cat;
        filterTiles();
    });

    searchInput.addEventListener('input', filterTiles);

    cartEl.addEventListener('click', function (e) {
        var rm = e.target.closest('.remove-line');
        if (rm) {
            cart.splice(parseInt(rm.dataset.idx, 10), 1);
            renderCart();
            return;
        }
        var step = e.target.closest('.step-btn');
        if (step) {
            var idx = parseInt(step.dataset.idx, 10);
            var delta = parseFloat(step.dataset.delta);
            var item = cart[idx];
            if (!item) return;
            var next = Math.round((item.qty + delta) * 100) / 100;
            if (next <= 0) {
                cart.splice(idx, 1);
            } else if (next > item.stock) {
                item.qty = item.stock;
            } else {
                item.qty = next;
            }
            renderCart();
        }
    });

    cartEl.addEventListener('change', function (e) {
        var inp = e.target.closest('.qty-input');
        if (!inp) return;
        var idx = parseInt(inp.dataset.idx, 10);
        var val = parseFloat(inp.value);
        var item = cart[idx];
        if (!item) return;
        if (!val || val <= 0) {
            cart.splice(idx, 1);
        } else if (val > item.stock) {
            item.qty = item.stock;
        } else {
            item.qty = Math.round(val * 100) / 100;
        }
        renderCart();
    });

    document.getElementById('clear-cart').addEventListener('click', function () {
        cart = [];
        renderCart();
    });

    customerSelect.addEventListener('change', checkSubmitState);
    paymentRadios.forEach(function (r) { r.addEventListener('change', checkSubmitState); });

    renderCart();
})();
</script>

<?php require_once 'inc/footer.php'; ?>
