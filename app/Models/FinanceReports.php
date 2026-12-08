<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class FinanceReports
{
    public const PAGE_SIZE = 25;
    public const SALE_STATUSES = ['unpaid' => 'Ожидает оплаты', 'partial' => 'Частично оплачена', 'paid' => 'Оплачена', 'cancelled' => 'Отменена'];
    public const PLAN_STATUSES = ['open' => 'Ожидается', 'overdue' => 'Просрочен', 'paid' => 'Оплачен', 'cancelled' => 'Отменен'];
    public const DEBT_STATUSES = ['overdue' => 'Есть просрочка', 'open' => 'Без просрочки'];
    public const RATE_STATUSES = ['active' => 'Действует', 'future' => 'Запланирована', 'expired' => 'Завершена', 'inactive' => 'Архив'];
    public const OPERATION_KINDS = [
        'payment' => 'Оплата курсанта', 'refund' => 'Возврат курсанту', 'manual_income' => 'Ручной приход',
        'manual_expense' => 'Ручной расход', 'payout' => 'Выплата сотруднику',
    ];
    public const SALE_CHANGES = [
        'student.sale_updated' => 'Редактирование', 'student.sale_deleted' => 'Отмена', 'student.sale_linked' => 'Привязка договора',
    ];

    private const SALE_PAYMENT_TOTALS = <<<'SQL'
        LEFT JOIN (
            SELECT sale_id, SUM(amount) AS paid_total, COUNT(*) AS payment_count
            FROM student_payments WHERE sale_id IS NOT NULL GROUP BY sale_id
        ) pay ON pay.sale_id = s.id
        SQL;

    private const STUDENT_GROUP = <<<'SQL'
        LEFT JOIN class_enrollments enrollment ON enrollment.id = (
            SELECT e.id FROM class_enrollments e
            WHERE e.student_id = student.id AND e.status = 'active'
            ORDER BY e.id DESC LIMIT 1
        )
        LEFT JOIN student_classes class ON class.id = enrollment.class_id
        SQL;

    private const PAYMENT_ROWS = <<<'SQL'
        SELECT p.id, p.student_id, p.sale_id, p.kassa_id, p.paid_on, p.amount AS signed_amount, p.notes,
               CONCAT_WS(' ', student.last_name, student.first_name, student.middle_name) AS student_name,
               CONCAT_WS(' ', acceptor.last_name, acceptor.first_name) AS actor_name,
               s.service_name, k.name AS account_name, c.id AS contract_id, c.contract_number, c.counterparty,
               CASE WHEN p.amount < 0 THEN 'refund' ELSE 'payment' END AS kind
        FROM student_payments p
        JOIN users student ON student.id = p.student_id
        JOIN users acceptor ON acceptor.id = p.accepted_by
        JOIN kassas k ON k.id = p.kassa_id
        LEFT JOIN student_sales s ON s.id = p.sale_id
        LEFT JOIN crm_contracts c ON c.id = COALESCE(p.contract_id, s.contract_id)
        SQL;

    // Each posting source appears once. Bank statement totals are reconciliation data.
    private const LEDGER = <<<'SQL'
        SELECT p.id, p.kassa_id, p.paid_on AS occurred_at, p.amount AS signed_amount,
               CASE WHEN p.amount < 0 THEN 'refund' ELSE 'payment' END AS kind,
               s.service_name AS category_name,
               CONCAT_WS(' ', student.last_name, student.first_name, student.middle_name) AS counterparty,
               p.notes, p.accepted_by AS actor_id, p.student_id
        FROM student_payments p
        JOIN users student ON student.id = p.student_id
        LEFT JOIN student_sales s ON s.id = p.sale_id
        UNION ALL
        SELECT m.id, m.kassa_id, m.occurred_at,
               CASE WHEN m.direction = 'income' THEN m.amount ELSE -m.amount END,
               CASE WHEN m.direction = 'income' THEN 'manual_income' ELSE 'manual_expense' END,
               category.name, m.counterparty, m.notes, m.created_by, NULL
        FROM finance_cash_movements m
        LEFT JOIN finance_categories category ON category.id = m.category_id
        UNION ALL
        SELECT posting.id, posting.kassa_id, posting.occurred_at, -posting.amount, 'payout',
               category.name,
               CONCAT_WS(' ', employee.last_name, employee.first_name, employee.middle_name),
               posting.reason, posting.created_by, NULL
        FROM finance_staff_postings posting
        JOIN users employee ON employee.id = posting.employee_id
        LEFT JOIN finance_categories category ON category.id = posting.category_id
        WHERE posting.kind = 'payout' AND posting.kassa_id IS NOT NULL
        SQL;

    private const CASH_TOTALS = [
        'received' => 'SUM(GREATEST(signed_amount, 0))',
        'spent' => 'SUM(GREATEST(-signed_amount, 0))',
        'net' => 'SUM(signed_amount)',
    ];

    public static function sales(array $filters, bool $debtsOnly = false): array
    {
        $overdue = $debtsOnly ? <<<'SQL'
            GREATEST(COALESCE((SELECT SUM(i.amount) FROM finance_installments i
                 WHERE i.sale_id = s.id AND i.status = 'active' AND i.due_on < ?), 0) - COALESCE(pay.paid_total, 0), 0)
            SQL : '0';
        $sql = <<<SQL
            SELECT s.id, s.id AS sale_id, s.student_id, s.sold_on, s.status, s.service_name, s.notes, s.amount,
                   CONCAT_WS(' ', student.last_name, student.first_name, student.middle_name) AS student_name,
                   CONCAT_WS(' ', seller.last_name, seller.first_name) AS seller_name,
                   class.group_number, class.classroom, c.contract_number, c.counterparty, c.id AS contract_id,
                   COALESCE(pay.paid_total, 0) AS paid_total, COALESCE(pay.payment_count, 0) AS payment_count,
                   GREATEST(s.amount - COALESCE(pay.paid_total, 0), 0) AS debt_total,
                   {$overdue} AS overdue_total,
                   CASE WHEN s.status = 'cancelled' THEN 'cancelled' WHEN COALESCE(pay.paid_total, 0) >= s.amount THEN 'paid'
                        WHEN COALESCE(pay.paid_total, 0) > 0 THEN 'partial' ELSE 'unpaid' END AS report_status
            FROM student_sales s
            JOIN users student ON student.id = s.student_id
            JOIN users seller ON seller.id = s.sold_by
            LEFT JOIN crm_contracts c ON c.id = s.contract_id
            SQL;
        $sql .= "\n" . self::SALE_PAYMENT_TOTALS . "\n" . self::STUDENT_GROUP;
        $search = ['student_name', 'service_name', 'contract_number', 'counterparty', 'group_number', 'seller_name'];
        if ($debtsOnly) {
            return self::paginate(
                "SELECT sale.*, CASE WHEN overdue_total > 0 THEN 'overdue' ELSE 'open' END AS debt_status
                 FROM ({$sql}) sale WHERE status = 'active' AND debt_total > 0",
                $filters, $search, 'sold_on DESC, id DESC',
                summary: ['sold' => 'SUM(amount)', 'debt' => 'SUM(debt_total)', 'overdue' => 'SUM(overdue_total)'],
                date: 'sold_on', exact: ['status' => 'debt_status', 'sale' => 'sale_id'], params: [date('Y-m-d')]
            );
        }
        return self::paginate($sql, $filters, $search, 'sold_on DESC, id DESC',
            summary: [
                'sold' => "SUM(CASE WHEN status = 'active' THEN amount ELSE 0 END)",
                'paid' => "SUM(CASE WHEN status = 'active' THEN paid_total ELSE 0 END)",
                'debt' => "SUM(CASE WHEN status = 'active' THEN debt_total ELSE 0 END)",
            ], date: 'sold_on', exact: ['status' => 'report_status', 'sale' => 'sale_id']
        );
    }

    public static function payments(array $filters): array
    {
        return self::paginate(self::PAYMENT_ROWS, $filters, ['student_name', 'service_name', 'contract_number', 'counterparty', 'actor_name', 'account_name', 'notes'],
            'paid_on DESC, id DESC', summary: self::CASH_TOTALS, date: 'paid_on', exact: ['account' => 'kassa_id', 'type' => 'kind', 'sale' => 'sale_id']
        );
    }

    public static function installments(array $filters): array
    {
        return self::paginate(self::installmentQuery(), $filters, ['student_name', 'service_name', 'contract_number', 'group_number', 'notes'],
            "(report_status = 'cancelled') ASC, due_on ASC, id ASC",
            summary: ['planned' => "SUM(CASE WHEN status = 'active' THEN amount ELSE 0 END)", 'open' => 'SUM(remaining)',
                'overdue' => "SUM(CASE WHEN report_status = 'overdue' THEN remaining ELSE 0 END)"],
            date: 'due_on', exact: ['status' => 'report_status', 'sale' => 'sale_id'], params: [date('Y-m-d')]
        );
    }

    public static function saleStudentId(int $saleId): ?int
    {
        $statement = Database::connection()->prepare('SELECT student_id FROM student_sales WHERE id = ?');
        $statement->execute([$saleId]);
        $studentId = $statement->fetchColumn();
        return $studentId === false ? null : (int) $studentId;
    }

    public static function saleSettlements(int $saleId): ?array
    {
        $pdo = Database::connection();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            // Keep the payment list and installment balances on the same snapshot.
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $pdo->beginTransaction();
        }

        try {
            $statement = $pdo->prepare(<<<'SQL'
                SELECT s.id, s.student_id, s.sold_on, s.service_name, s.amount, s.status, s.notes, c.contract_number,
                       CONCAT_WS(' ', student.last_name, student.first_name, student.middle_name) AS student_name,
                       CONCAT_WS(' ', seller.last_name, seller.first_name) AS seller_name
                FROM student_sales s
                JOIN users student ON student.id = s.student_id
                JOIN users seller ON seller.id = s.sold_by
                LEFT JOIN crm_contracts c ON c.id = s.contract_id
                WHERE s.student_id = (SELECT student_id FROM student_sales WHERE id = ?)
                ORDER BY s.sold_on DESC, s.id DESC
                SQL);
            $statement->execute([$saleId]);
            $sales = $statement->fetchAll();
            if (!$sales) {
                return null;
            }
            $studentId = (int) $sales[0]['student_id'];

            $statement = $pdo->prepare(self::PAYMENT_ROWS . ' WHERE p.student_id = ? AND s.student_id = p.student_id ORDER BY p.paid_on DESC, p.id DESC');
            $statement->execute([$studentId]);
            $payments = $statement->fetchAll();

            $statement = $pdo->prepare(self::installmentQuery() . " WHERE plan.student_id = ? AND plan.status = 'active' ORDER BY due_on, id");
            $statement->execute([date('Y-m-d'), $studentId]);
            $installments = $statement->fetchAll();

            $paidBySale = [];
            foreach ($payments as $payment) {
                $id = $payment['sale_id'];
                $paidBySale[$id] = ($paidBySale[$id] ?? 0) + (float) $payment['signed_amount'];
            }

            $chargedTotal = 0.0;
            $debtTotal = 0.0;
            foreach ($sales as $index => $sale) {
                $paid = $paidBySale[$sale['id']] ?? 0.0;
                $sales[$index]['paid_total'] = $paid;
                if ($sale['status'] === 'active') {
                    $chargedTotal += (float) $sale['amount'];
                    $debtTotal += max(0, (float) $sale['amount'] - $paid);
                }
            }

            $overdue = array_filter($installments, static fn (array $item): bool => $item['report_status'] === 'overdue');
            return [
                'studentName' => $sales[0]['student_name'],
                'sales' => $sales,
                'payments' => $payments,
                'installments' => $installments,
                'totals' => [
                    'charged' => $chargedTotal,
                    'paid' => array_sum($paidBySale),
                    'debt' => $debtTotal,
                    'overdue' => array_sum(array_column($overdue, 'remaining')),
                ],
            ];
        } finally {
            if ($ownsTransaction) {
                $pdo->rollBack();
            }
        }
    }

    private static function installmentQuery(): string
    {
        $base = <<<'SQL'
            SELECT i.*, s.student_id, s.service_name, c.id AS contract_id, c.contract_number, class.group_number,
                   CONCAT_WS(' ', student.last_name, student.first_name, student.middle_name) AS student_name,
                   CASE WHEN i.status = 'cancelled' THEN 0 ELSE LEAST(i.amount, GREATEST(0, COALESCE(pay.paid_total, 0) - COALESCE((
                       SELECT SUM(previous.amount) FROM finance_installments previous
                       WHERE previous.sale_id = i.sale_id AND previous.status = 'active'
                         AND (previous.due_on < i.due_on OR (previous.due_on = i.due_on AND previous.id < i.id))
                   ), 0))) END AS applied_amount
            FROM finance_installments i
            JOIN student_sales s ON s.id = i.sale_id AND s.status = 'active'
            JOIN users student ON student.id = s.student_id
            LEFT JOIN crm_contracts c ON c.id = s.contract_id
            SQL;
        $base .= "\n" . self::SALE_PAYMENT_TOTALS . "\n" . self::STUDENT_GROUP;
        return <<<SQL
            SELECT plan.*,
                   CASE WHEN status = 'cancelled' THEN 0 ELSE amount - applied_amount END AS remaining,
                   CASE WHEN status = 'cancelled' THEN 'cancelled' WHEN applied_amount >= amount THEN 'paid'
                        WHEN due_on < ? THEN 'overdue' ELSE 'open' END AS report_status
            FROM ({$base}) plan
            SQL;
    }

    public static function planSales(?int $saleId = null): array
    {
        $sql = <<<'SQL'
            SELECT s.id, s.service_name, c.contract_number,
                   CONCAT_WS(' ', student.last_name, student.first_name, student.middle_name) AS student_name,
                   s.amount - COALESCE(pay.paid_total, 0) AS remaining,
                   s.amount - COALESCE((SELECT SUM(amount) FROM finance_installments i
                     WHERE i.sale_id = s.id AND i.status = 'active'), 0) AS available
            FROM student_sales s
            JOIN users student ON student.id = s.student_id
            LEFT JOIN crm_contracts c ON c.id = s.contract_id
            SQL;
        $sql .= "\n" . self::SALE_PAYMENT_TOTALS . " WHERE s.status = 'active'";
        $sql .= $saleId === null ? '' : ' AND s.id = ?';
        $statement = Database::connection()->prepare($sql . ' HAVING remaining > 0 AND available > 0 ORDER BY student_name, s.sold_on DESC, s.id DESC');
        $statement->execute($saleId === null ? [] : [$saleId]);
        return $statement->fetchAll();
    }

    public static function statements(array $filters): array
    {
        return self::paginate(
            'SELECT statement.*, k.name AS account_name FROM finance_statement_entries statement JOIN kassas k ON k.id = statement.kassa_id',
            $filters, ['reference', 'account_name', 'notes'], 'period_to DESC, id DESC',
            summary: ['received' => 'SUM(received_amount)', 'spent' => 'SUM(spent_amount)', 'pending' => "SUM(status = 'pending')"],
            date: 'period_to', exact: ['status' => 'status', 'account' => 'kassa_id'], periodStart: 'period_from'
        );
    }

    public static function staffBalances(array $filters): array
    {
        $sql = <<<'SQL'
            SELECT employee.id, employee.id AS employee_id, employee.role, employee.status,
                   CONCAT_WS(' ', employee.last_name, employee.first_name, employee.middle_name) AS employee_name,
                   COALESCE(postings.accrued, 0) AS accrued, COALESCE(postings.paid, 0) AS paid,
                   COALESCE(postings.accrued - postings.paid, 0) AS balance,
                   CASE WHEN postings.accrued > postings.paid THEN 'due' ELSE 'clear' END AS balance_status
            FROM users employee
            LEFT JOIN (
                SELECT employee_id, SUM(CASE WHEN kind = 'accrual' THEN amount ELSE 0 END) AS accrued,
                       SUM(CASE WHEN kind = 'payout' THEN amount ELSE 0 END) AS paid
                FROM finance_staff_postings GROUP BY employee_id
            ) postings ON postings.employee_id = employee.id
            WHERE employee.role <> 'student' AND (employee.status <> 'deleted' OR postings.employee_id IS NOT NULL)
            SQL;
        return self::paginate($sql, $filters, ['employee_name'], 'balance DESC, employee_name, id',
            summary: ['accrued' => 'SUM(accrued)', 'paid' => 'SUM(paid)', 'balance' => 'SUM(balance)'],
            exact: ['status' => 'balance_status', 'employee' => 'employee_id']
        );
    }

    public static function staffHistory(array $filters): array
    {
        $sql = <<<'SQL'
            SELECT p.*, CONCAT_WS(' ', employee.last_name, employee.first_name, employee.middle_name) AS employee_name,
                   CONCAT_WS(' ', actor.last_name, actor.first_name) AS actor_name, k.name AS account_name
            FROM finance_staff_postings p
            JOIN users employee ON employee.id = p.employee_id
            JOIN users actor ON actor.id = p.created_by
            LEFT JOIN kassas k ON k.id = p.kassa_id
            SQL;
        return self::paginate($sql, $filters, ['employee_name', 'actor_name', 'reason', 'notes', 'account_name'], 'occurred_at DESC, id DESC',
            summary: ['accrued' => "SUM(CASE WHEN kind = 'accrual' THEN amount ELSE 0 END)", 'paid' => "SUM(CASE WHEN kind = 'payout' THEN amount ELSE 0 END)"],
            date: 'occurred_at', exact: ['type' => 'kind', 'employee' => 'employee_id']
        );
    }

    public static function operations(array $filters): array
    {
        $sql = 'SELECT movement.*, k.name AS account_name, CONCAT_WS(" ", actor.last_name, actor.first_name) AS actor_name
                FROM (' . self::LEDGER . ') movement JOIN kassas k ON k.id = movement.kassa_id LEFT JOIN users actor ON actor.id = movement.actor_id';
        return self::paginate($sql, $filters, ['account_name', 'actor_name', 'counterparty', 'category_name', 'notes'],
            'occurred_at DESC, id DESC, kind', summary: self::CASH_TOTALS, date: 'occurred_at', exact: ['type' => 'kind', 'account' => 'kassa_id']
        );
    }

    public static function recentOperations(int $accountId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT * FROM (' . self::LEDGER . ') movement WHERE kassa_id = ? ORDER BY occurred_at DESC, id DESC, kind LIMIT 5'
        );
        $statement->execute([$accountId]);
        return $statement->fetchAll();
    }

    public static function saleChanges(array $filters): array
    {
        $sql = <<<'SQL'
            SELECT audit.id, audit.created_at, audit.action_key, audit.action_name, audit.actor_name, audit.details,
                   audit.sale_id, COALESCE(s.student_id, CASE WHEN audit.entity_type = 'user' THEN audit.entity_id END) AS student_id,
                   COALESCE(JSON_UNQUOTE(JSON_EXTRACT(audit.details, '$.service_name')), s.service_name) AS service_name,
                   COALESCE(JSON_UNQUOTE(JSON_EXTRACT(audit.details, '$.sold_on')), s.sold_on) AS sold_on,
                   CONCAT_WS(' ', student.last_name, student.first_name, student.middle_name) AS student_name, c.contract_number
            FROM (
                SELECT raw.*, CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(raw.details, '$.sale_id')),
                    CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(raw.details, '$.name')) REGEXP '^Продажа №[0-9]+$'
                    THEN SUBSTRING(JSON_UNQUOTE(JSON_EXTRACT(raw.details, '$.name')), CHAR_LENGTH('Продажа №') + 1) END) AS UNSIGNED) AS sale_id
                FROM (
                    SELECT id, created_at, action_key, action_name, actor_name, entity_type, entity_id, IF(JSON_VALID(details), details, '{}') AS details
                    FROM activity_logs WHERE action_key IN ('student.sale_updated', 'student.sale_deleted', 'student.sale_linked')
                ) raw
            ) audit
            LEFT JOIN student_sales s ON s.id = audit.sale_id
            LEFT JOIN users student ON student.id = COALESCE(s.student_id, CASE WHEN audit.entity_type = 'user' THEN audit.entity_id END)
            LEFT JOIN crm_contracts c ON c.id = CASE WHEN audit.entity_type = 'contract' THEN audit.entity_id ELSE s.contract_id END
            SQL;
        return self::paginate($sql, $filters, ['student_name', 'actor_name', 'service_name', 'contract_number', 'details'],
            'created_at DESC, id DESC', date: 'created_at', exact: ['type' => 'action_key', 'sale' => 'sale_id']
        );
    }

    public static function accounts(array $filters): array
    {
        $ledger = self::LEDGER;
        $sql = <<<SQL
            SELECT k.*, COALESCE(total.balance, 0) AS balance, COALESCE(total.received_today, 0) AS received_today,
                   COALESCE(total.spent_today, 0) AS spent_today
            FROM kassas k LEFT JOIN (
                SELECT kassa_id, SUM(signed_amount) AS balance,
                       SUM(CASE WHEN DATE(occurred_at) = ? THEN GREATEST(signed_amount, 0) ELSE 0 END) AS received_today,
                       SUM(CASE WHEN DATE(occurred_at) = ? THEN GREATEST(-signed_amount, 0) ELSE 0 END) AS spent_today
                FROM ({$ledger}) movement GROUP BY kassa_id
            ) total ON total.kassa_id = k.id
            SQL;
        return self::paginate($sql, $filters, ['name', 'description'], 'status, kind DESC, name, id',
            summary: ['balance' => 'SUM(balance)', 'received' => 'SUM(received_today)', 'spent' => 'SUM(spent_today)'],
            exact: ['type' => 'kind', 'status' => 'status'], params: [date('Y-m-d'), date('Y-m-d')]
        );
    }

    public static function categories(array $filters): array
    {
        return self::paginate('SELECT * FROM finance_categories', $filters, ['name', 'notes'], 'sort_order, name, id',
            summary: ['income' => "SUM(direction = 'income')", 'expense' => "SUM(direction = 'expense')"],
            exact: ['type' => 'direction', 'status' => 'status']
        );
    }

    public static function rates(array $filters): array
    {
        $sql = <<<'SQL'
            SELECT rate.*, CONCAT_WS(' ', employee.last_name, employee.first_name, employee.middle_name) AS employee_name,
                   CASE WHEN rate.status = 'inactive' THEN 'inactive' WHEN starts_on > ? THEN 'future'
                        WHEN ends_on < ? THEN 'expired' ELSE 'active' END AS report_status
            FROM finance_piecework_rates rate LEFT JOIN users employee ON employee.id = rate.employee_id
            SQL;
        return self::paginate($sql, $filters, ['employee_name', 'qualification', 'notes'], 'status, activity, starts_on DESC, id DESC',
            exact: ['type' => 'activity', 'status' => 'report_status', 'employee' => 'employee_id'], params: [date('Y-m-d'), date('Y-m-d')]
        );
    }

    public static function accountOptions(): array
    {
        return Database::connection()->query('SELECT id, name, kind, status FROM kassas ORDER BY status, name')->fetchAll();
    }

    public static function categoryOptions(): array
    {
        return Database::connection()->query("SELECT id, name, direction FROM finance_categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
    }

    public static function staffOptions(): array
    {
        return Database::connection()->query(
            "SELECT u.id, u.status, CONCAT_WS(' ', u.last_name, u.first_name, u.middle_name) AS name FROM users u
             WHERE u.role <> 'student' AND (u.status <> 'deleted' OR EXISTS (SELECT 1 FROM finance_staff_postings p WHERE p.employee_id = u.id)
                OR EXISTS (SELECT 1 FROM finance_piecework_rates r WHERE r.employee_id = u.id)) ORDER BY name, u.id"
        )->fetchAll();
    }

    private static function paginate(
        string $sql,
        array $filters,
        array $search,
        string $order,
        array $summary = [],
        ?string $date = null,
        array $exact = [],
        array $params = [],
        ?string $periodStart = null
    ): array {
        $where = [];
        if ($filters['search'] !== '') {
            $where[] = "INSTR(LOWER(CONCAT_WS(' ', " . implode(', ', $search) . ')), LOWER(?)) > 0';
            $params[] = $filters['search'];
        }
        if ($date !== null && $filters['date_from'] !== '') {
            $where[] = "{$date} >= ?";
            $params[] = $filters['date_from'];
        }
        if ($date !== null && $filters['date_to'] !== '') {
            $where[] = 'DATE(' . ($periodStart ?? $date) . ') <= ?';
            $params[] = $filters['date_to'];
        }
        foreach ($exact as $filter => $column) {
            if (($filters[$filter] ?? '') !== '') {
                $where[] = "{$column} = ?";
                $params[] = $filters[$filter];
            }
        }
        $source = " FROM ({$sql}) report" . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $fields = ['COUNT(*) AS row_count'];
        foreach ($summary as $key => $expression) {
            $fields[] = "COALESCE({$expression}, 0) AS `{$key}`";
        }
        $pdo = Database::connection();
        $count = $pdo->prepare('SELECT ' . implode(', ', $fields) . $source);
        $count->execute($params);
        $metrics = $count->fetch();
        $pages = max(1, (int) ceil((int) $metrics['row_count'] / self::PAGE_SIZE));
        $page = min(max(1, $filters['page']), $pages);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $statement = $pdo->prepare('SELECT *' . $source . " ORDER BY {$order} LIMIT " . self::PAGE_SIZE . " OFFSET {$offset}");
        $statement->execute($params);
        return ['rows' => $statement->fetchAll(), 'metrics' => $metrics, 'page' => $page, 'pages' => $pages];
    }
}
