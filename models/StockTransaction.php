<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Product.php';
require_once __DIR__ . '/FinanceTransaction.php';
require_once __DIR__ . '/Supplier.php';
require_once __DIR__ . '/Customer.php';

class StockTransaction extends Database {
    private function validateMovement($data): void {
        if (empty($data['product_id']) || !is_numeric($data['quantity']) || (float)$data['quantity'] <= 0) {
            throw new InvalidArgumentException('A valid product and quantity greater than 0 are required.');
        }
        if (!is_numeric($data['unit_price']) || (float)$data['unit_price'] < 0) {
            throw new InvalidArgumentException('A valid unit price is required.');
        }
    }

    public function getAll($type = null) {
        $sql = "
            SELECT
                st.*,
                p.name AS product_name,
                p.unit AS product_unit,
                u.full_name AS created_by_name,
                CASE
                    WHEN st.party_type = 'customer' THEN c.name
                    WHEN st.party_type = 'supplier' THEN s.name
                    ELSE NULL
                END AS party_name
            FROM stock_transactions st
            LEFT JOIN products p ON st.product_id = p.id
            LEFT JOIN users u ON st.created_by = u.id
            LEFT JOIN customers c ON st.party_type = 'customer' AND st.party_id = c.id
            LEFT JOIN suppliers s ON st.party_type = 'supplier' AND st.party_id = s.id
            WHERE 1=1
        ";
        $params = [];
        if ($type === 'in' || $type === 'out') {
            $sql .= " AND st.type = ?";
            $params[] = $type;
        }
        $sql .= " ORDER BY st.transaction_date DESC, st.created_at DESC";
        return $this->fetchAll($sql, $params);
    }

    public function getByReference(string $reference, string $date) {
        return $this->fetchAll("
            SELECT st.*, p.name AS product_name, p.unit AS product_unit
            FROM stock_transactions st
            LEFT JOIN products p ON st.product_id = p.id
            WHERE st.reference = ? AND st.transaction_date = ? AND st.type = 'out'
            ORDER BY st.id ASC
        ", [$reference, $date]);
    }

    public function getById($id) {
        return $this->fetchOne("SELECT * FROM stock_transactions WHERE id = ?", [(int)$id]);
    }

    public function stockIn($data) {
        $this->validateMovement($data);
        $this->db->begin_transaction();
        try {
            $qty = (float)$data['quantity'];
            $unitPrice = (float)$data['unit_price'];
            $total = $qty * $unitPrice;
            $partyId = !empty($data['party_id']) ? (int)$data['party_id'] : null;
            $partyType = $partyId ? 'supplier' : 'none';
            $paymentStatus = ($data['payment_status'] ?? 'paid') === 'unpaid' ? 'unpaid' : 'paid';
            $reference = trim($data['reference'] ?? '') ?: 'PO-' . date('YmdHis');

            $id = $this->insert("
                INSERT INTO stock_transactions
                    (product_id, type, quantity, unit_price, total_amount, party_type, party_id, reference, notes, transaction_date, created_by)
                VALUES (?, 'in', ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                (int)$data['product_id'],
                $qty,
                $unitPrice,
                $total,
                $partyType,
                $partyId,
                $reference,
                trim($data['notes'] ?? ''),
                $data['transaction_date'] ?? date('Y-m-d'),
                (int)$data['created_by']
            ]);

            $prod = new Product();
            $product = $prod->getById((int)$data['product_id']);
            if (!$product || $prod->updateStock((int)$data['product_id'], $qty) !== 1) {
                throw new RuntimeException('Product not found.');
            }

            if ($partyType === 'supplier' && $partyId && $paymentStatus === 'unpaid') {
                $supplier = new Supplier();
                $supplier->updateBalance($partyId, $total);
            }

            $fin = new FinanceTransaction();
            $fin->create([
                'type' => 'debit',
                'category' => 'purchase',
                'amount' => $total,
                'description' => 'Stock purchase: ' . $product['name'] . ' (' . formatQty($qty, $product['unit']) . ')',
                'party_type' => $partyId ? 'supplier' : 'other',
                'party_id' => $partyId,
                'reference' => $reference,
                'payment_status' => $paymentStatus,
                'technical_notes' => trim($data['notes'] ?? ''),
                'transaction_date' => $data['transaction_date'] ?? date('Y-m-d'),
                'created_by' => (int)$data['created_by']
            ]);

            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function stockOut($data) {
        $this->validateMovement($data);
        $this->db->begin_transaction();
        try {
            $qty = (float)$data['quantity'];
            $unitPrice = (float)$data['unit_price'];
            $total = $qty * $unitPrice;
            $partyId = !empty($data['party_id']) ? (int)$data['party_id'] : null;
            $partyType = $partyId ? 'customer' : 'none';
            $paymentStatus = ($data['payment_status'] ?? 'paid') === 'unpaid' ? 'unpaid' : 'paid';
            $reference = trim($data['reference'] ?? '') ?: 'OUT-' . date('YmdHis');

            $prod = new Product();
            $product = $prod->getById((int)$data['product_id']);
            if (!$product || $prod->decreaseStock((int)$data['product_id'], $qty) !== 1) {
                throw new RuntimeException('Insufficient stock or product not found.');
            }

            $id = $this->insert("
                INSERT INTO stock_transactions
                    (product_id, type, quantity, unit_price, total_amount, party_type, party_id, reference, notes, transaction_date, created_by)
                VALUES (?, 'out', ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                (int)$data['product_id'],
                $qty,
                $unitPrice,
                $total,
                $partyType,
                $partyId,
                $reference,
                trim($data['notes'] ?? ''),
                $data['transaction_date'] ?? date('Y-m-d'),
                (int)$data['created_by']
            ]);

            if ($partyType === 'customer' && $partyId && $paymentStatus === 'unpaid') {
                $cust = new Customer();
                $cust->updateBalance($partyId, $total);
            }

            $fin = new FinanceTransaction();
            $fin->create([
                'type' => 'credit',
                'category' => 'sale',
                'amount' => $total,
                'description' => 'Stock dispatch: ' . $product['name'] . ' (' . formatQty($qty, $product['unit']) . ')',
                'party_type' => $partyId ? 'customer' : 'other',
                'party_id' => $partyId,
                'reference' => $reference,
                'payment_status' => $paymentStatus,
                'technical_notes' => trim($data['notes'] ?? ''),
                'transaction_date' => $data['transaction_date'] ?? date('Y-m-d'),
                'created_by' => (int)$data['created_by']
            ]);

            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function getTopSellingProducts(int $limit = 5): array {
        return $this->fetchAll("
            SELECT
                p.id,
                p.name,
                p.unit,
                c.name AS category_name,
                COALESCE(SUM(st.quantity), 0) AS qty_sold,
                COALESCE(SUM(st.total_amount), 0) AS revenue
            FROM stock_transactions st
            INNER JOIN products p ON st.product_id = p.id
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE st.type = 'out'
            GROUP BY p.id, p.name, p.unit, c.name
            ORDER BY revenue DESC
            LIMIT ?
        ", [$limit]);
    }

    public function getRecent($limit = 8) {
        return $this->fetchAll("
            SELECT st.*, p.name AS product_name, p.unit AS product_unit
            FROM stock_transactions st
            LEFT JOIN products p ON st.product_id = p.id
            ORDER BY st.created_at DESC
            LIMIT ?
        ", [(int)$limit]);
    }
}
