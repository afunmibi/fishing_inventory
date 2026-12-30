<?php
require_once __DIR__ . '/Database.php';

class Report extends Database {
    public function getFinancialSummary(string $from, string $to): array {
        $row = $this->fetchOne("
            SELECT
                COALESCE(SUM(CASE WHEN type = 'credit' AND category = 'sale' THEN amount ELSE 0 END), 0) AS gross_sales,
                SUM(CASE WHEN type = 'credit' AND category = 'sale' THEN 1 ELSE 0 END) AS sales_count,
                COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END), 0) AS total_inflows,
                COALESCE(SUM(CASE WHEN type = 'debit' AND category = 'purchase' THEN amount ELSE 0 END), 0) AS total_purchases,
                COALESCE(SUM(CASE WHEN type = 'debit' AND category = 'expense' THEN amount ELSE 0 END), 0) AS total_expenses,
                COALESCE(SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END), 0) AS total_outflows,
                COALESCE(SUM(CASE WHEN type = 'credit' AND payment_status = 'unpaid' THEN amount ELSE 0 END), 0) AS unpaid_sales,
                COALESCE(SUM(CASE WHEN type = 'credit' AND category = 'payment_received' THEN amount ELSE 0 END), 0) AS debt_collected,
                COALESCE(SUM(CASE WHEN type = 'debit' AND category = 'payment_made' THEN amount ELSE 0 END), 0) AS supplier_payouts
            FROM financial_transactions
            WHERE transaction_date BETWEEN ? AND ?
        ", [$from, $to]);

        $cogsRow = $this->fetchOne("
            SELECT
                COALESCE(SUM(st.total_amount), 0) AS stock_sales_revenue,
                COALESCE(SUM(st.quantity * p.cost_price), 0) AS estimated_cogs,
                COALESCE(SUM(st.quantity), 0) AS total_qty_sold
            FROM stock_transactions st
            INNER JOIN products p ON st.product_id = p.id
            WHERE st.type = 'out' AND st.transaction_date BETWEEN ? AND ?
        ", [$from, $to]);

        $grossSales = (float)($row['gross_sales'] ?? 0);
        $salesCount = (int)($row['sales_count'] ?? 0);
        $cogs = (float)($cogsRow['estimated_cogs'] ?? 0);
        $grossProfit = $grossSales - $cogs;
        $expenses = (float)($row['total_expenses'] ?? 0);
        $netOperatingProfit = $grossProfit - $expenses;
        $marginPct = $grossSales > 0 ? ($grossProfit / $grossSales) * 100 : 0.0;
        $inflows = (float)($row['total_inflows'] ?? 0);
        $outflows = (float)($row['total_outflows'] ?? 0);

        return [
            'gross_sales' => $grossSales,
            'sales_count' => $salesCount,
            'avg_order_value' => $salesCount > 0 ? ($grossSales / $salesCount) : 0.0,
            'total_inflows' => $inflows,
            'total_purchases' => (float)($row['total_purchases'] ?? 0),
            'total_expenses' => $expenses,
            'total_outflows' => $outflows,
            'net_cashflow' => $inflows - $outflows,
            'unpaid_sales' => (float)($row['unpaid_sales'] ?? 0),
            'debt_collected' => (float)($row['debt_collected'] ?? 0),
            'supplier_payouts' => (float)($row['supplier_payouts'] ?? 0),
            'estimated_cogs' => $cogs,
            'gross_profit' => $grossProfit,
            'net_operating_profit' => $netOperatingProfit,
            'margin_pct' => $marginPct,
            'total_qty_sold' => (float)($cogsRow['total_qty_sold'] ?? 0),
        ];
    }

    public function getPeriodComparison(string $from, string $to): array {
        $startTs = strtotime($from);
        $endTs = strtotime($to);
        $days = max(1, (int)round(($endTs - $startTs) / 86400) + 1);

        $prevTo = date('Y-m-d', $startTs - 86400);
        $prevFrom = date('Y-m-d', $startTs - ($days * 86400));

        $curr = $this->getFinancialSummary($from, $to);
        $prev = $this->getFinancialSummary($prevFrom, $prevTo);

        $pct = function (float $now, float $before): ?float {
            if ($before <= 0) {
                return $now > 0 ? 100.0 : null;
            }
            return (($now - $before) / $before) * 100;
        };

        return [
            'prev_from' => $prevFrom,
            'prev_to' => $prevTo,
            'sales_delta' => $pct($curr['gross_sales'], $prev['gross_sales']),
            'profit_delta' => $pct($curr['gross_profit'], $prev['gross_profit']),
            'outflows_delta' => $pct($curr['total_outflows'], $prev['total_outflows']),
        ];
    }

    public function getDailySeries(string $from, string $to): array {
        $rows = $this->fetchAll("
            SELECT
                transaction_date,
                COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END), 0) AS credits,
                COALESCE(SUM(CASE WHEN type = 'debit' THEN amount ELSE 0 END), 0) AS debits
            FROM financial_transactions
            WHERE transaction_date BETWEEN ? AND ?
            GROUP BY transaction_date
            ORDER BY transaction_date ASC
        ", [$from, $to]);

        $byDate = [];
        foreach ($rows as $r) {
            $byDate[$r['transaction_date']] = [
                'credits' => (float)$r['credits'],
                'debits' => (float)$r['debits'],
            ];
        }

        $startTs = strtotime($from);
        $endTs = strtotime($to);
        $daySpan = max(1, (int)round(($endTs - $startTs) / 86400) + 1);

        $series = [];
        if ($daySpan <= 14) {
            for ($ts = $startTs; $ts <= $endTs; $ts += 86400) {
                $d = date('Y-m-d', $ts);
                $series[] = [
                    'date' => $d,
                    'label' => $daySpan <= 7 ? date('D d', $ts) : date('M d', $ts),
                    'full_label' => date('M d, Y', $ts),
                    'credits' => $byDate[$d]['credits'] ?? 0.0,
                    'debits' => $byDate[$d]['debits'] ?? 0.0,
                ];
            }
        } else {
            $slice = array_slice($rows, -14);
            foreach ($slice as $r) {
                $ts = strtotime($r['transaction_date']);
                $series[] = [
                    'date' => $r['transaction_date'],
                    'label' => date('M d', $ts),
                    'full_label' => date('M d, Y', $ts),
                    'credits' => (float)$r['credits'],
                    'debits' => (float)$r['debits'],
                ];
            }
        }

        return $series;
    }

    public function getProductProfitability(string $from, string $to): array {
        return $this->fetchAll("
            SELECT
                p.id,
                p.name,
                p.unit,
                c.name AS category_name,
                p.cost_price,
                p.selling_price,
                COALESCE(SUM(st.quantity), 0) AS qty_sold,
                COALESCE(SUM(st.total_amount), 0) AS revenue,
                COALESCE(SUM(st.quantity * p.cost_price), 0) AS est_cost
            FROM stock_transactions st
            INNER JOIN products p ON st.product_id = p.id
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE st.type = 'out' AND st.transaction_date BETWEEN ? AND ?
            GROUP BY p.id, p.name, p.unit, c.name, p.cost_price, p.selling_price
            ORDER BY revenue DESC
        ", [$from, $to]);
    }

    public function getCategoryBreakdown(string $from, string $to): array {
        return $this->fetchAll("
            SELECT
                c.id,
                c.name AS category_name,
                COUNT(DISTINCT p.id) AS variety_count,
                COALESCE(SUM(p.stock_quantity), 0) AS current_stock,
                COALESCE(SUM(p.stock_quantity * p.selling_price), 0) AS stock_retail_value,
                COALESCE(sales.qty_sold, 0) AS qty_sold,
                COALESCE(sales.revenue, 0) AS period_revenue
            FROM categories c
            LEFT JOIN products p ON p.category_id = c.id
            LEFT JOIN (
                SELECT
                    p2.category_id,
                    SUM(st.quantity) AS qty_sold,
                    SUM(st.total_amount) AS revenue
                FROM stock_transactions st
                INNER JOIN products p2 ON st.product_id = p2.id
                WHERE st.type = 'out' AND st.transaction_date BETWEEN ? AND ?
                GROUP BY p2.category_id
            ) sales ON sales.category_id = c.id
            GROUP BY c.id, c.name, sales.qty_sold, sales.revenue
            ORDER BY period_revenue DESC, stock_retail_value DESC
        ", [$from, $to]);
    }

    public function getInventoryHealth(int $velocityDays = 30): array {
        return $this->fetchAll("
            SELECT
                p.id,
                p.name,
                p.unit,
                c.name AS category_name,
                p.cost_price,
                p.selling_price,
                p.stock_quantity,
                p.reorder_level,
                (p.stock_quantity * p.cost_price) AS cost_value,
                (p.stock_quantity * p.selling_price) AS retail_value,
                COALESCE(v.qty_sold_30d, 0) AS qty_sold_30d
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN (
                SELECT product_id, SUM(quantity) AS qty_sold_30d
                FROM stock_transactions
                WHERE type = 'out' AND transaction_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                GROUP BY product_id
            ) v ON v.product_id = p.id
            ORDER BY (p.stock_quantity <= p.reorder_level) DESC, retail_value DESC
        ", [$velocityDays]);
    }

    public function getTopCustomers(string $from, string $to, int $limit = 10): array {
        return $this->fetchAll("
            SELECT
                c.id,
                c.name,
                c.phone,
                c.balance,
                COUNT(ft.id) AS order_count,
                COALESCE(SUM(ft.amount), 0) AS total_spent
            FROM customers c
            LEFT JOIN financial_transactions ft
                ON ft.party_type = 'customer'
                AND ft.party_id = c.id
                AND ft.category = 'sale'
                AND ft.transaction_date BETWEEN ? AND ?
            GROUP BY c.id, c.name, c.phone, c.balance
            HAVING total_spent > 0 OR c.balance > 0
            ORDER BY total_spent DESC, c.balance DESC
            LIMIT ?
        ", [$from, $to, $limit]);
    }

    public function getTopSuppliers(string $from, string $to, int $limit = 10): array {
        return $this->fetchAll("
            SELECT
                s.id,
                s.name,
                s.phone,
                s.balance,
                COUNT(ft.id) AS purchase_count,
                COALESCE(SUM(ft.amount), 0) AS total_supplied
            FROM suppliers s
            LEFT JOIN financial_transactions ft
                ON ft.party_type = 'supplier'
                AND ft.party_id = s.id
                AND ft.category = 'purchase'
                AND ft.transaction_date BETWEEN ? AND ?
            GROUP BY s.id, s.name, s.phone, s.balance
            HAVING total_supplied > 0 OR s.balance > 0
            ORDER BY total_supplied DESC, s.balance DESC
            LIMIT ?
        ", [$from, $to, $limit]);
    }

    public function getLedgerForExport(string $from, string $to): array {
        return $this->fetchAll("
            SELECT
                ft.transaction_date,
                ft.type,
                ft.category,
                ft.amount,
                ft.payment_status,
                ft.reference,
                ft.description,
                CASE
                    WHEN ft.party_type = 'customer' THEN c.name
                    WHEN ft.party_type = 'supplier' THEN s.name
                    ELSE 'Walk-in / Other'
                END AS party_name
            FROM financial_transactions ft
            LEFT JOIN customers c ON ft.party_type = 'customer' AND ft.party_id = c.id
            LEFT JOIN suppliers s ON ft.party_type = 'supplier' AND ft.party_id = s.id
            WHERE ft.transaction_date BETWEEN ? AND ?
            ORDER BY ft.transaction_date DESC, ft.id DESC
        ", [$from, $to]);
    }
}
