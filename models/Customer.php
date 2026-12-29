<?php
require_once __DIR__ . '/Database.php';

class Customer extends Database {
    public function getAll() {
        return $this->fetchAll("SELECT * FROM customers ORDER BY name");
    }

    public function getById($id) {
        return $this->fetchOne("SELECT * FROM customers WHERE id = ?", [$id]);
    }

    public function create($data) {
        return $this->insert("
            INSERT INTO customers (name, phone, email, address) VALUES (?, ?, ?, ?)
        ", [$data['name'], $data['phone'], $data['email'], $data['address']]);
    }

    public function save($id, $data) {
        return parent::update("
            UPDATE customers SET name = ?, phone = ?, email = ?, address = ? WHERE id = ?
        ", [$data['name'], $data['phone'], $data['email'], $data['address'], $id]);
    }

    public function remove($id) {
        return parent::delete("DELETE FROM customers WHERE id = ?", [$id]);
    }

    public function updateBalance($id, $amount) {
        parent::update("UPDATE customers SET balance = balance + ? WHERE id = ?", [$amount, $id]);
    }
}
