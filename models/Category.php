<?php
require_once __DIR__ . '/Database.php';

class Category extends Database {
    public function getAll() {
        return $this->fetchAll("SELECT c.*, (SELECT COUNT(*) FROM products WHERE category_id = c.id) as product_count FROM categories c ORDER BY c.name");
    }

    public function getById($id) {
        return $this->fetchOne("SELECT * FROM categories WHERE id = ?", [$id]);
    }

    public function create($name, $description) {
        return $this->insert("INSERT INTO categories (name, description) VALUES (?, ?)", [$name, $description]);
    }

    public function save($id, $name, $description) {
        return parent::update("UPDATE categories SET name = ?, description = ? WHERE id = ?", [$name, $description, $id]);
    }

    public function remove($id) {
        return parent::delete("DELETE FROM categories WHERE id = ?", [$id]);
    }
}
