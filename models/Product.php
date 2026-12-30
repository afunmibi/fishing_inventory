<?php
require_once __DIR__ . '/Database.php';

class Product extends Database {
    public function getAll() {
        return $this->fetchAll("
            SELECT p.*, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            ORDER BY p.name ASC
        ");
    }

    public function getLowStock() {
        return $this->fetchAll("
            SELECT p.*, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE (p.stock_quantity <= p.reorder_level AND p.reorder_level > 0) OR p.stock_quantity <= 0
            ORDER BY p.stock_quantity ASC
        ");
    }

    public function getInventoryStats(): array {
        $row = $this->fetchOne("
            SELECT
                COUNT(*) AS total_products,
                COALESCE(SUM(stock_quantity), 0) AS total_units,
                COALESCE(SUM(stock_quantity * cost_price), 0) AS cost_value,
                COALESCE(SUM(stock_quantity * selling_price), 0) AS retail_value,
                SUM(CASE WHEN (stock_quantity <= reorder_level AND reorder_level > 0) OR stock_quantity <= 0 THEN 1 ELSE 0 END) AS low_stock_count,
                SUM(CASE WHEN stock_quantity <= 0 THEN 1 ELSE 0 END) AS out_of_stock_count
            FROM products
        ");
        $cost = (float)($row['cost_value'] ?? 0);
        $retail = (float)($row['retail_value'] ?? 0);
        $margin = $retail > 0 ? (($retail - $cost) / $retail) * 100 : 0;

        return [
            'total_products' => (int)($row['total_products'] ?? 0),
            'total_units' => (float)($row['total_units'] ?? 0),
            'cost_value' => $cost,
            'retail_value' => $retail,
            'estimated_profit' => $retail - $cost,
            'margin_pct' => $margin,
            'low_stock_count' => (int)($row['low_stock_count'] ?? 0),
            'out_of_stock_count' => (int)($row['out_of_stock_count'] ?? 0),
        ];
    }

    public function getCategoryValuation(): array {
        return $this->fetchAll("
            SELECT
                c.name AS category_name,
                COUNT(p.id) AS product_count,
                COALESCE(SUM(p.stock_quantity), 0) AS total_stock,
                COALESCE(SUM(p.stock_quantity * p.selling_price), 0) AS retail_value
            FROM categories c
            LEFT JOIN products p ON p.category_id = c.id
            GROUP BY c.id, c.name
            ORDER BY retail_value DESC
        ");
    }

    public function getById($id) {
        return $this->fetchOne("
            SELECT p.*, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.id = ?
        ", [$id]);
    }

    public function create($data) {
        return $this->insert("
            INSERT INTO products (category_id, name, description, cost_price, selling_price, stock_quantity, unit, reorder_level)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            (int)$data['category_id'],
            trim($data['name']),
            trim($data['description'] ?? ''),
            (float)$data['cost_price'],
            (float)$data['selling_price'],
            (float)($data['stock_quantity'] ?? 0),
            trim($data['unit'] ?? 'kg'),
            (float)($data['reorder_level'] ?? 0)
        ]);
    }

    public function save($id, $data) {
        return parent::update("
            UPDATE products
            SET category_id = ?, name = ?, description = ?, cost_price = ?, selling_price = ?, stock_quantity = ?, unit = ?, reorder_level = ?
            WHERE id = ?
        ", [
            (int)$data['category_id'],
            trim($data['name']),
            trim($data['description'] ?? ''),
            (float)$data['cost_price'],
            (float)$data['selling_price'],
            (float)$data['stock_quantity'],
            trim($data['unit'] ?? 'kg'),
            (float)($data['reorder_level'] ?? 0),
            (int)$id
        ]);
    }

    public function remove($id) {
        return parent::delete("DELETE FROM products WHERE id = ?", [(int)$id]);
    }

    public function updateStock($id, $quantity) {
        return parent::update(
            "UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?",
            [(float)$quantity, (int)$id]
        );
    }

    public function decreaseStock($id, $quantity) {
        return parent::update(
            "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?",
            [(float)$quantity, (int)$id, (float)$quantity]
        );
    }
}
