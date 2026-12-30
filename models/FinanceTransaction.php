<?php
require_once __DIR__ . '/Database.php';

class FinanceTransaction extends Database {
    public function getAll($filters = []) {
        $sql = "
            SELECT
                ft.*,
                u.full_name AS created_by_name,
                CASE
                    WHEN ft.party_type = 'customer' THEN c.name
                    WHEN ft.party_type = 'supplier' THEN s.name
                    ELSE NULL
                END AS party_name
            FROM financial_transactions ft
            LEFT JOIN users u ON ft.created_by = u.id
            LEFT JOIN customers c ON ft.party_type = 'customer' AND ft.party_id = c.id
            LEFT JOIN suppliers s ON ft.party_type = 'supplier' AND ft.party_id = s.id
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
        if (!empty($filters['search'])) {
            $sql .= " AND (ft.description LIKE ? OR ft.reference LIKE ? OR c.name LIKE ? OR s.name LIKE ?)";
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like, $like, $like);
        }

        $sql .= " ORDER BY
            CASE WHEN ft.payment_status = 'unpaid' THEN 0 ELSE 1 END,
            ft.transaction_date DESC,
            ft.created_at DESC";
        return $this->fetchAll($sql, $params);
    }

    public function getById($id) {
        return $this->fetchOne("
            SELECT
                ft.*,
                u.full_name AS created_by_name,
                CASE
                    WHEN ft.party_type = 'customer' THEN c.name
                    WHEN ft.party_type = 'supplier' THEN s.name
                    ELSE NULL
                END AS party_name
            FROM financial_transactions ft
            LEFT JOIN users u ON ft.created_by = u.id
            LEFT JOIN customers c ON ft.party_type = 'customer' AND ft.party_id = c.id
            LEFT JOIN suppliers s ON ft.party_type = 'supplier' AND ft.party_id = s.id
            WHERE ft.id = ?
        ", [(int)$id]);
    }

    public function create($data) {
        $status = ($data['payment_status'] ?? 'unpaid') === 'paid' ? 'paid' : 'unpaid';
        $partyId = !empty($data['party_id']) ? (int)$data['party_id'] : null;
        return $this->insert("
            INSERT INTO financial_transactions
                (type, category, amount, description, party_type, party_id, reference, payment_status, technical_notes, transaction_date, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $data['type'],
            $data['category'],
            (float)$data['amount'],
            trim($data['description'] ?? ''),
            $data['party_type'] ?? 'other',
            $partyId,
            trim($data['reference'] ?? ''),
            $status,
            trim($data['technical_notes'] ?? ''),
            $data['transaction_date'] ?? date('Y-m-d'),
            (int)$data['created_by']
        ]);
    }

    public function recordManualEntry(array $data): int {
        $amount = (float)($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        $category = $data['category'] ?? 'expense';
        $type = in_array($category, ['sale', 'payment_received'], true) ? 'credit' : 'debit';
        if ($category === 'adjustment') {
            $type = ($data['type'] ?? 'credit') === 'debit' ? 'debit' : 'credit';
        }

        $partyType = $data['party_type'] ?? 'other';
        $partyId = !empty($data['party_id']) ? (int)$data['party_id'] : null;
        $status = ($data['payment_status'] ?? 'paid') === 'unpaid' ? 'unpaid' : 'paid';

        $this->db->begin_transaction();
        try {
            $id = $this->create([
                'type' => $type,
                'category' => $category,
                'amount' => $amount,
                'description' => $data['description'] ?? '',
                'party_type' => $partyId ? $partyType : 'other',
                'party_id' => $partyId,
                'reference' => $data['reference'] ?? '',
                'payment_status' => $status,
                'technical_notes' => $data['technical_notes'] ?? '',
                'transaction_date' => $data['transaction_date'] ?? date('Y-m-d'),
                'created_by' => $data['created_by']
            ]);

            if ($category === 'payment_received' && $partyType === 'customer' && $partyId) {
                parent::update("UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?", [$amount, $partyId]);
            } elseif ($category === 'payment_made' && $partyType === 'supplier' && $partyId) {
                parent::update("UPDATE suppliers SET balance = GREATEST(0, balance - ?) WHERE id = ?", [$amount, $partyId]);
            }

            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function markAsPaid($id) {
        $this->db->begin_transaction();
        try {
            $tx = $this->fetchOne("SELECT * FROM financial_transactions WHERE id = ? FOR UPDATE", [(int)$id]);
            if (!$tx || $tx['payment_status'] === 'paid') {
                $this->db->commit();
                return 0;
            }

            $affected = parent::update("UPDATE financial_transactions SET payment_status = 'paid' WHERE id = ?", [(int)$id]);

            if ($tx['party_type'] === 'customer' && !empty($tx['party_id']) && $tx['type'] === 'credit') {
                parent::update(
                    "UPDATE customers SET balance = GREATEST(0, balance - ?) WHERE id = ?",
                    [(float)$tx['amount'], (int)$tx['party_id']]
                );
            } elseif ($tx['party_type'] === 'supplier' && !empty($tx['party_id']) && $tx['type'] === 'debit') {
                parent::update(
                    "UPDATE suppliers SET balance = GREATEST(0, balance - ?) WHERE id = ?",
                    [(float)$tx['amount'], (int)$tx['party_id']]
                );
            }

            $this->db->commit();
            return $affected;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function getTotals(): array {
        $row = $this->fetchOne("
            SELECT
                COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END), 0) AS total_credit,
                COALESCE(SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END), 0) AS total_debit,
                COALESCE(SUM(CASE WHEN type = 'credit' AND payment_status = 'unpaid' THEN amount ELSE 0 END), 0) AS unpaid_receivables,
                COALESCE(SUM(CASE WHEN type = 'debit' AND payment_status = 'unpaid' THEN amount ELSE 0 END), 0) AS unpaid_payables,
                SUM(CASE WHEN payment_status = 'unpaid' THEN 1 ELSE 0 END) AS unpaid_count,
                COALESCE(SUM(CASE WHEN type = 'credit' AND transaction_date = CURDATE() THEN amount ELSE 0 END), 0) AS today_sales
            FROM financial_transactions
        ");
        $credit = (float)($row['total_credit'] ?? 0);
        $debit = (float)($row['total_debit'] ?? 0);

        return [
            'total_credit' => $credit,
            'total_debit' => $debit,
            'balance' => $credit - $debit,
            'unpaid_receivables' => (float)($row['unpaid_receivables'] ?? 0),
            'unpaid_payables' => (float)($row['unpaid_payables'] ?? 0),
            'unpaid_count' => (int)($row['unpaid_count'] ?? 0),
            'today_sales' => (float)($row['today_sales'] ?? 0),
        ];
    }

    public function getDailySummary(int $days = 7): array {
        $rows = $this->fetchAll("
            SELECT
                transaction_date,
                COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END), 0) AS credits,
                COALESCE(SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END), 0) AS debits
            FROM financial_transactions
            WHERE transaction_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
            GROUP BY transaction_date
            ORDER BY transaction_date ASC
        ", [$days - 1]);

        $byDate = [];
        foreach ($rows as $r) {
            $byDate[$r['transaction_date']] = [
                'credits' => (float)$r['credits'],
                'debits' => (float)$r['debits'],
            ];
        }

        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $series[] = [
                'date' => $d,
                'label' => date('D', strtotime($d)),
                'full_label' => date('M d', strtotime($d)),
                'credits' => $byDate[$d]['credits'] ?? 0.0,
                'debits' => $byDate[$d]['debits'] ?? 0.0,
            ];
        }
        return $series;
    }

    public function getRecent($limit = 8) {
        return $this->fetchAll("
            SELECT
                ft.*,
                u.full_name AS created_by_name,
                CASE
                    WHEN ft.party_type = 'customer' THEN c.name
                    WHEN ft.party_type = 'supplier' THEN s.name
                    ELSE NULL
                END AS party_name
            FROM financial_transactions ft
            LEFT JOIN users u ON ft.created_by = u.id
            LEFT JOIN customers c ON ft.party_type = 'customer' AND ft.party_id = c.id
            LEFT JOIN suppliers s ON ft.party_type = 'supplier' AND ft.party_id = s.id
            ORDER BY ft.transaction_date DESC, ft.created_at DESC
            LIMIT ?
        ", [(int)$limit]);
    }
}
