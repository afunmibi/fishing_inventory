<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Product.php';
require_once __DIR__ . '/FinanceTransaction.php';
require_once __DIR__ . '/Supplier.php';
require_once __DIR__ . '/Customer.php';

class StockTransaction extends Database {
    private function validateMovement($data) {
        if (empty($data['product_id']) || !is_numeric($data['quantity']) || (float)$data['quantity'] <= 0) {
            throw new InvalidArgumentException('A valid product and quantity are required.');
        }
        if (!is_numeric($data['unit_price']) || (float)$data['unit_price'] < 0) {
            throw new InvalidArgumentException('A valid unit price is required.');
        }
    }

    public function getAll() {
        return $this->fetchAll("
            SELECT st.*, p.name as product_name, u.full_name as created_by_name
            FROM stock_transactions st
            LEFT JOIN products p ON st.product_id = p.id
            LEFT JOIN users u ON st.created_by = u.id
            ORDER BY st.transaction_date DESC, st.created_at DESC
        ");
    }

    public function getById($id) {
        return $this->fetchOne("SELECT * FROM stock_transactions WHERE id = ?", [$id]);
    }

    public function stockIn($data) {
        $this->validateMovement($data);
        $this->db->begin_transaction();
        try {
            $total = $data['quantity'] * $data['unit_price'];
            $id = $this->insert("
                INSERT INTO stock_transactions (product_id, type, quantity, unit_price, total_amount, party_type, party_id, reference, notes, transaction_date, created_by)
                VALUES (?, 'in', ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [$data['product_id'], $data['quantity'], $data['unit_price'], $total, $data['party_type'], $data['party_id'], $data['reference'], $data['notes'], $data['transaction_date'], $data['created_by']]);

            $prod = new Product();
            if ($prod->updateStock($data['product_id'], $data['quantity']) !== 1) {
                throw new RuntimeException('Product not found.');
            }

            if ($data['party_type'] === 'supplier' && $data['party_id']) {
                $supplier = new Supplier();
                $supplier->updateBalance($data['party_id'], $total);
            }

            $fin = new FinanceTransaction();
            $fin->create([
                'type' => 'debit',
                'category' => 'purchase',
                'amount' => $total,
                'description' => 'Stock purchase: ' . $data['reference'],
                'party_type' => $data['party_type'] === 'supplier' ? 'supplier' : 'other',
                'party_id' => $data['party_type'] === 'supplier' ? $data['party_id'] : null,
                'reference' => $data['reference'],
                'payment_status' => 'paid',
                'technical_notes' => '',
                'transaction_date' => $data['transaction_date'],
                'created_by' => $data['created_by']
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
            $total = $data['quantity'] * $data['unit_price'];

            $prod = new Product();
            if ($prod->decreaseStock($data['product_id'], $data['quantity']) !== 1) {
                throw new RuntimeException('Insufficient stock or product not found.');
            }

            $id = $this->insert("
                INSERT INTO stock_transactions (product_id, type, quantity, unit_price, total_amount, party_type, party_id, reference, notes, transaction_date, created_by)
                VALUES (?, 'out', ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [$data['product_id'], $data['quantity'], $data['unit_price'], $total, $data['party_type'], $data['party_id'], $data['reference'], $data['notes'], $data['transaction_date'], $data['created_by']]);

            if ($data['party_type'] === 'customer' && $data['party_id']) {
                $cust = new Customer();
                $cust->updateBalance($data['party_id'], $total);
            }

            $fin = new FinanceTransaction();
            $fin->create([
                'type' => 'credit',
                'category' => 'sale',
                'amount' => $total,
                'description' => 'Sale: ' . $data['reference'],
                'party_type' => $data['party_type'] === 'customer' ? 'customer' : 'other',
                'party_id' => $data['party_type'] === 'customer' ? $data['party_id'] : null,
                'reference' => $data['reference'],
                'payment_status' => 'paid',
                'technical_notes' => '',
                'transaction_date' => $data['transaction_date'],
                'created_by' => $data['created_by']
            ]);

            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function getRecent($limit = 10) {
        return $this->fetchAll("
            SELECT st.*, p.name as product_name
            FROM stock_transactions st
            LEFT JOIN products p ON st.product_id = p.id
            ORDER BY st.created_at DESC LIMIT ?
        ", [$limit]);
    }
}
