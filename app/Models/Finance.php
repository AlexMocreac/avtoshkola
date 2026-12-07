<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class Finance
{
    public const ACCOUNT_KINDS = ['cash' => 'Касса', 'bank' => 'Банковский счет'];
    public const DIRECTIONS = ['income' => 'Доход', 'expense' => 'Расход'];
    public const STAFF_KINDS = ['accrual' => 'Начисление', 'payout' => 'Выплата'];
    public const RATE_ACTIVITIES = ['practice' => 'Вождение', 'theory' => 'Теория'];
    public const RATE_BASES = ['hour' => 'За учебный час', 'lesson' => 'За занятие', 'percent' => 'От стоимости занятия'];
    public const STATEMENT_STATUSES = ['pending' => 'К сверке', 'reviewed' => 'Сверена'];
    public const RECORD_STATUSES = ['active' => 'Действует', 'inactive' => 'Архив'];

    public static function saveInstallment(array $data, int $actor, ?int $id): void
    {
        $amount = self::money($data['amount'] ?? null);
        $dueOn = self::requiredDate($data['due_on'] ?? null, 'Укажите срок оплаты.');
        $notes = self::text($data['notes'] ?? null, 255);
        $status = $id === null ? 'active' : self::choice(
            $data['status'] ?? 'active', ['active', 'cancelled'], 'Выберите статус взноса.'
        );

        $saleId = $id === null
            ? self::id($data['sale_id'] ?? null, 'Выберите продажу.')
            : (int) (self::record(Database::connection(), 'finance_installments', $id)['sale_id'] ?? 0);
        self::transaction(function (PDO $pdo) use ($saleId, $actor, $id, $amount, $dueOn, $notes, $status): void {
            $sale = self::record($pdo, 'student_sales', $saleId, true);
            if (!$sale || $sale['status'] !== 'active') {
                throw new RuntimeException('Выберите действующую продажу.');
            }
            if ($id === null) {
                $paid = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM student_payments WHERE sale_id = ?');
                $paid->execute([$saleId]);
                if ((float) $paid->fetchColumn() >= (float) $sale['amount']) {
                    throw new RuntimeException('Эта продажа уже полностью оплачена.');
                }
            }
            if ($status === 'active' && self::scheduledTotal($saleId, $id) + (float) $amount > (float) $sale['amount'] + 0.00001) {
                throw new RuntimeException('Сумма взносов по графику превышает сумму продажи.');
            }
            self::saveRecord($pdo, 'finance_installments', [
                'sale_id' => $saleId, 'due_on' => $dueOn, 'amount' => $amount, 'notes' => $notes, 'status' => $status,
            ], $actor, $id);
        });
    }

    public static function scheduledTotal(int $saleId, ?int $excluding = null): float
    {
        $statement = Database::connection()->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM finance_installments WHERE sale_id = ? AND status = 'active' AND id <> ?"
        );
        $statement->execute([$saleId, $excluding ?? 0]);
        return (float) $statement->fetchColumn();
    }

    public static function saveAccount(array $data, User $actor, ?int $id): void
    {
        $values = [
            'name' => self::text($data['name'] ?? null, 120),
            'description' => self::text($data['description'] ?? null, 255),
            'status' => self::choice($data['status'] ?? 'active', array_keys(self::RECORD_STATUSES), 'Выберите статус счета.'),
        ];
        self::transaction(function (PDO $pdo) use ($data, $values, $actor, $id): void {
            $account = $id === null ? null : self::record($pdo, 'kassas', $id, true);
            if ($id !== null && !$account) {
                throw new RuntimeException('Касса или счет не найдены.');
            }
            $kind = self::choice($data['kind'] ?? ($account['kind'] ?? 'cash'), array_keys(self::ACCOUNT_KINDS), 'Выберите тип счета.');
            if ($account && $account['kind'] === 'bank' && $kind !== 'bank') {
                $statements = $pdo->prepare('SELECT 1 FROM finance_statement_entries WHERE kassa_id = ? LIMIT 1');
                $statements->execute([$id]);
                if ($statements->fetchColumn()) {
                    throw new RuntimeException('Для счета уже есть банковские выписки.');
                }
            }
            $accountId = EducationFinance::saveKassa($values, $actor->id, $id, $kind);
            ActivityLog::record($id === null ? 'kassa.created' : 'kassa.updated',
                $id === null ? 'Создана касса' : 'Обновлена касса', $actor, [], 'kassa', $accountId,
                ['name' => $values['name']]
            );
        });
    }

    public static function saveStatement(array $data, int $actor, ?int $id): void
    {
        $from = self::requiredDate($data['period_from'] ?? null, 'Укажите начало периода выписки.');
        $to = self::requiredDate($data['period_to'] ?? null, 'Укажите конец периода выписки.');
        if ($from > $to) {
            throw new RuntimeException('Конец периода должен быть не раньше начала.');
        }
        $reference = self::text($data['reference'] ?? null, 120);
        if ($reference === null) {
            throw new RuntimeException('Укажите номер или название выписки.');
        }
        $values = [
            'kassa_id' => self::id($data['kassa_id'] ?? null, 'Выберите банковский счет.'),
            'period_from' => $from, 'period_to' => $to, 'reference' => $reference,
            'received_amount' => self::money($data['received_amount'] ?? '0', false),
            'spent_amount' => self::money($data['spent_amount'] ?? '0', false),
            'status' => self::choice($data['status'] ?? 'pending', array_keys(self::STATEMENT_STATUSES), 'Выберите статус сверки.'),
            'notes' => self::text($data['notes'] ?? null, 255),
        ];
        self::transaction(function (PDO $pdo) use ($values, $actor, $id): void {
            $account = self::record($pdo, 'kassas', $values['kassa_id'], true);
            if (!$account || $account['kind'] !== 'bank') {
                throw new RuntimeException('Выберите банковский счет.');
            }
            self::saveRecord($pdo, 'finance_statement_entries', $values, $actor, $id);
        });
    }

    public static function saveCategory(array $data, int $actor, ?int $id): void
    {
        $name = self::text($data['name'] ?? null, 120);
        if ($name === null) {
            throw new RuntimeException('Укажите название статьи.');
        }
        $order = filter_var($data['sort_order'] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 999999]]);
        if ($order === false) {
            throw new RuntimeException('Укажите порядок от 0 до 999999.');
        }
        $values = [
            'name' => $name, 'sort_order' => $order,
            'direction' => self::choice($data['direction'] ?? null, array_keys(self::DIRECTIONS), 'Выберите тип статьи.'),
            'status' => self::choice($data['status'] ?? 'active', array_keys(self::RECORD_STATUSES), 'Выберите статус статьи.'),
            'notes' => self::text($data['notes'] ?? null, 255),
        ];
        self::transaction(function (PDO $pdo) use ($values, $actor, $id): void {
            $category = $id === null ? null : self::record($pdo, 'finance_categories', $id, true);
            if ($category && $category['direction'] !== $values['direction']) {
                $used = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM finance_cash_movements WHERE category_id = ?)
                                              OR EXISTS (SELECT 1 FROM finance_staff_postings WHERE category_id = ?)');
                $used->execute([$id, $id]);
                if ($used->fetchColumn()) {
                    throw new RuntimeException('По статье уже есть операции. Тип статьи изменить нельзя.');
                }
            }
            self::saveRecord($pdo, 'finance_categories', $values, $actor, $id);
        });
    }

    public static function addMovement(array $data, int $actor): void
    {
        $direction = self::choice($data['direction'] ?? null, array_keys(self::DIRECTIONS), 'Выберите вид операции.');
        $values = [
            'kassa_id' => self::id($data['kassa_id'] ?? null, 'Выберите кассу или счет.'),
            'category_id' => self::id($data['category_id'] ?? null, 'Выберите статью.', optional: true),
            'direction' => $direction, 'amount' => self::money($data['amount'] ?? null),
            'occurred_at' => self::timestamp($data['occurred_at'] ?? null),
            'counterparty' => self::text($data['counterparty'] ?? null, 190), 'notes' => self::text($data['notes'] ?? null, 255),
            'created_by' => $actor,
        ];
        self::transaction(function (PDO $pdo) use ($values, $direction): void {
            self::checkPostingAccount($pdo, $values['kassa_id'], $values['category_id'], $direction);
            self::insert($pdo, 'finance_cash_movements', $values);
        });
    }

    public static function addStaffPosting(array $data, int $actor): void
    {
        $kind = self::choice($data['kind'] ?? null, array_keys(self::STAFF_KINDS), 'Выберите вид расчета.');
        $reason = self::text($data['reason'] ?? null, 190);
        if ($reason === null) {
            throw new RuntimeException('Укажите основание расчета.');
        }
        $payout = $kind === 'payout';
        $values = [
            'employee_id' => self::id($data['employee_id'] ?? null, 'Выберите сотрудника.'), 'kind' => $kind,
            'amount' => self::money($data['amount'] ?? null), 'occurred_at' => self::timestamp($data['occurred_at'] ?? null),
            'reason' => $reason, 'notes' => self::text($data['notes'] ?? null, 255), 'created_by' => $actor,
            'kassa_id' => $payout ? self::id($data['kassa_id'] ?? null, 'Выберите кассу или счет.') : null,
            'category_id' => $payout ? self::id($data['category_id'] ?? null, 'Выберите статью.', optional: true) : null,
        ];
        self::transaction(function (PDO $pdo) use ($values, $payout): void {
            $employee = self::record($pdo, 'users', $values['employee_id'], true);
            if (!$employee || $employee['role'] === User::ROLE_STUDENT || (!$payout && $employee['status'] === User::STATUS_DELETED)) {
                throw new RuntimeException('Выберите сотрудника.');
            }
            if ($payout) {
                $balance = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN kind = 'accrual' THEN amount ELSE -amount END), 0)
                                         FROM finance_staff_postings WHERE employee_id = ?");
                $balance->execute([$values['employee_id']]);
                if ((float) $values['amount'] > (float) $balance->fetchColumn()) {
                    throw new RuntimeException('Сумма выплаты превышает остаток по сотруднику.');
                }
                self::checkPostingAccount($pdo, $values['kassa_id'], $values['category_id'], 'expense');
            }
            self::insert($pdo, 'finance_staff_postings', $values);
        });
    }

    public static function saveRate(array $data, int $actor, ?int $id): void
    {
        $start = self::optionalDate($data['starts_on'] ?? null);
        $end = self::optionalDate($data['ends_on'] ?? null);
        if ($start && $end && $start > $end) {
            throw new RuntimeException('Конец действия ставки должен быть не раньше начала.');
        }
        $basis = self::choice($data['rate_basis'] ?? null, array_keys(self::RATE_BASES), 'Выберите модель начисления.');
        $amount = self::money($data['amount'] ?? null);
        $employeeId = self::id($data['employee_id'] ?? null, 'Выберите сотрудника.', optional: true);
        $pdo = Database::connection();
        if ($employeeId !== null) {
            $employee = self::record($pdo, 'users', $employeeId);
            if (!$employee || $employee['role'] === User::ROLE_STUDENT) {
                throw new RuntimeException('Выберите сотрудника.');
            }
        }
        self::saveRecord($pdo, 'finance_piecework_rates', [
            'activity' => self::choice($data['activity'] ?? null, array_keys(self::RATE_ACTIVITIES), 'Выберите тип занятий.'),
            'employee_id' => $employeeId, 'qualification' => self::text($data['qualification'] ?? null, 120),
            'rate_basis' => $basis, 'amount' => $amount, 'starts_on' => $start, 'ends_on' => $end,
            'status' => self::choice($data['status'] ?? 'active', array_keys(self::RECORD_STATUSES), 'Выберите статус ставки.'),
            'notes' => self::text($data['notes'] ?? null, 255),
        ], $actor, $id);
    }

    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        return $year >= 1000 && checkdate($month, $day, $year) ? $value : null;
    }

    private static function requiredDate(mixed $value, string $message): string
    {
        return self::date($value) ?? throw new RuntimeException($message);
    }

    private static function optionalDate(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : self::requiredDate($value, 'Проверьте даты действия ставки.');
    }

    private static function timestamp(mixed $value): string
    {
        if (is_string($value) && self::date(substr($value, 0, 10))) {
            foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s'] as $format) {
                $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date->format('Y-m-d H:i:s');
                }
            }
        }
        throw new RuntimeException('Укажите дату и время операции.');
    }

    private static function text(mixed $value, int $limit): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        if (mb_strlen($value) > $limit) {
            throw new RuntimeException('Максимальная длина поля — ' . $limit . ' символов.');
        }
        return $value === '' ? null : $value;
    }

    private static function money(mixed $value, bool $positive = true): string
    {
        $value = is_scalar($value) ? str_replace(',', '.', trim((string) $value)) : '';
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value) || ($positive && (float) $value <= 0)) {
            throw new RuntimeException('Укажите корректную сумму с точностью до двух знаков.');
        }
        return $value;
    }

    private static function choice(mixed $value, array $choices, string $message): string
    {
        return in_array($value, $choices, true) ? $value : throw new RuntimeException($message);
    }

    private static function id(mixed $value, string $message, bool $optional = false): ?int
    {
        if ($optional && ($value === null || $value === '')) {
            return null;
        }
        if ((is_int($value) || is_string($value)) && ($id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))) {
            return $id;
        }
        throw new RuntimeException($message);
    }

    private static function checkPostingAccount(PDO $pdo, int $id, ?int $categoryId, string $direction): void
    {
        $account = self::record($pdo, 'kassas', $id, true);
        if (!$account || $account['status'] !== 'active') {
            throw new RuntimeException('Выберите действующую кассу или счет.');
        }
        if ($categoryId !== null) {
            $category = self::record($pdo, 'finance_categories', $categoryId, true);
            if (!$category || $category['status'] !== 'active' || $category['direction'] !== $direction) {
                throw new RuntimeException('Выберите действующую статью подходящего типа.');
            }
        }
    }

    private static function record(PDO $pdo, string $table, int $id, bool $lock = false): ?array
    {
        $statement = $pdo->prepare("SELECT * FROM {$table} WHERE id = ?" . ($lock ? ' FOR UPDATE' : ''));
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    private static function saveRecord(PDO $pdo, string $table, array $values, int $actor, ?int $id): void
    {
        $values['updated_by'] = $actor;
        if ($id === null) {
            self::insert($pdo, $table, $values + ['created_by' => $actor]);
            return;
        }
        if (!self::record($pdo, $table, $id)) {
            throw new RuntimeException('Запись не найдена.');
        }
        $assignments = implode(', ', array_map(static fn (string $column): string => "$column = :$column", array_keys($values)));
        $statement = $pdo->prepare("UPDATE {$table} SET {$assignments} WHERE id = :id");
        $statement->execute($values + ['id' => $id]);
    }

    private static function insert(PDO $pdo, string $table, array $values): void
    {
        $columns = implode(', ', array_keys($values));
        $placeholders = ':' . implode(', :', array_keys($values));
        $pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})")->execute($values);
    }

    private static function transaction(callable $write): void
    {
        $pdo = Database::connection();
        $ownsTransaction = !$pdo->inTransaction();
        $ownsTransaction ? $pdo->beginTransaction() : $pdo->exec('SAVEPOINT finance_write');
        try {
            $write($pdo);
            $ownsTransaction ? $pdo->commit() : $pdo->exec('RELEASE SAVEPOINT finance_write');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $ownsTransaction ? $pdo->rollBack() : $pdo->exec('ROLLBACK TO SAVEPOINT finance_write');
            }
            throw $exception;
        }
    }
}
