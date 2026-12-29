<?php
require_once __DIR__ . '/Database.php';

class Product extends Database {
    public function getAll() {
        return $this->fetchAll("
            SELECT p.*, c.name as category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            ORDER BY p.name
        ");
    }

    public function getLowStock() {
        return $this->fetchAll("
            SELECT p.*, c.name as category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.stock_quantity <= p.reorder_level AND p.reorder_level > 0
            ORDER BY p.stock_quantity ASC
        ");
    }

    public function getById($id) {
        return $this->fetchOne("
            SELECT p.*, c.name as category_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.id = ?
        ", [$id]);
    }

    public function create($data) {
        return $this->insert("
            INSERT INTO products (category_id, name, description, cost_price, selling_price, stock_quantity, unit, reorder_level)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ", [$data['category_id'], $data['name'], $data['description'], $data['cost_price'], $data['selling_price'], $data['stock_quantity'], $data['unit'], $data['reorder_level']]);
    }

    public function save($id, $data) {
        return parent::update("
            UPDATE products SET category_id = ?, name = ?, description = ?, cost_price = ?, selling_price = ?, stock_quantity = ?, unit = ?, reorder_level = ?
            WHERE id = ?
        ", [$data['category_id'], $data['name'], $data['description'], $data['cost_price'], $data['selling_price'], $data['stock_quantity'], $data['unit'], $data['reorder_level'], $id]);
    }

    public function remove($id) {
        return parent::delete("DELETE FROM products WHERE id = ?", [$id]);
    }

    public function updateStock($id, $quantity) {
        return parent::update(
            "UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?",
            [$quantity, $id]
        );
    }

    public function decreaseStock($id, $quantity) {
        return parent::update(
            "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?",
            [$quantity, $id, $quantity]
        );
    }
}
