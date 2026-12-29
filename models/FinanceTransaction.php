<?php
require_once __DIR__ . '/Database.php';

class FinanceTransaction extends Database {
    public function getAll($filters = []) {
        $sql = "
            SELECT ft.*, u.full_name as created_by_name
            FROM financial_transactions ft
            LEFT JOIN users u ON ft.created_by = u.id
            WHERE 1=1
        ";
        $params = [];

        if (!empty($filters['type'])) {
            $sql .= " AND ft.type = ?";
            $params[] = $filters['type'];
        }
        if (!empty($filters['category'])) {
            $sql .= " AND ft.category = ?";
            $params[] = $filters['category'];
        }
        if (!empty($filters['from'])) {
            $sql .= " AND ft.transaction_date >= ?";
            $params[] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $sql .= " AND ft.transaction_date <= ?";
            $params[] = $filters['to'];
        }
        if (!empty($filters['party_type'])) {
            $sql .= " AND ft.party_type = ?";
            $params[] = $filters['party_type'];
        }
        if (!empty($filters['payment_status'])) {
            $sql .= " AND ft.payment_status = ?";
            $params[] = $filters['payment_status'];
        }

        $sql .= " ORDER BY
            CASE WHEN ft.payment_status = 'unpaid' THEN 0 ELSE 1 END,
            ft.transaction_date DESC,
            ft.created_at DESC";
        return $this->fetchAll($sql, $params);
    }

    public function create($data) {
        $status = $data['payment_status'] ?? 'unpaid';
        return $this->insert("
            INSERT INTO financial_transactions (type, category, amount, description, party_type, party_id, reference, payment_status, technical_notes, transaction_date, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [$data['type'], $data['category'], $data['amount'], $data['description'], $data['party_type'], $data['party_id'], $data['reference'], $status, $data['technical_notes'] ?? '', $data['transaction_date'], $data['created_by']]);
    }

    public function markAsPaid($id) {
        return parent::update("UPDATE financial_transactions SET payment_status = 'paid' WHERE id = ?", [$id]);
    }

    public function getTotals() {
        $credits = $this->fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM financial_transactions WHERE type = 'credit'");
        $debits = $this->fetchOne("SELECT COALESCE(SUM(amount), 0) as total FROM financial_transactions WHERE type = 'debit'");
        return [
            'total_credit' => $credits['total'],
            'total_debit' => $debits['total'],
            'balance' => $credits['total'] - $debits['total']
        ];
    }

    public function getRecent($limit = 10) {
        return $this->fetchAll("
            SELECT ft.*, u.full_name as created_by_name
            FROM financial_transactions ft
            LEFT JOIN users u ON ft.created_by = u.id
            ORDER BY ft.created_at DESC LIMIT ?
        ", [$limit]);
    }
}
