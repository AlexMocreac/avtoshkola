<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Models\Contract;
use App\Models\EducationFinance;
use App\Models\Finance;
use App\Models\FinanceReports;
use App\Models\User;

function financeCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = Database::connection();
$pdo->beginTransaction();
try {
    $suffix = bin2hex(random_bytes(5));
    $actorStatement = $pdo->prepare(
        "INSERT INTO users (login, first_name, last_name, role, status, password_hash)
         VALUES (?, 'Тест', 'Финансы', 'director', 'active', ?)"
    );
    $actorStatement->execute(['finance.actor.' . $suffix, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
    $actor = (int) $pdo->lastInsertId();
    $student = User::create([
        'login' => 'finance.student.' . $suffix, 'first_name' => 'Тест', 'last_name' => 'Курсант',
        'role' => User::ROLE_STUDENT, 'password' => bin2hex(random_bytes(16)),
    ], $actor);
    $today = date('Y-m-d');
    $contract = Contract::create([
        'student_id' => $student->id, 'counterparty' => $student->fullName(), 'subject' => 'Тест финансов',
        'signed_on' => $today, 'status' => 'active',
    ], $actor);
    $account = EducationFinance::saveKassa(['name' => 'Счет ' . $suffix], $actor, kind: 'bank');
    $service = EducationFinance::saveService(['name' => 'Обучение ' . $suffix, 'price' => '1200.00'], $actor);
    $sale = EducationFinance::createSale($student->id, ['service_id' => $service, 'contract_id' => $contract], $actor);

    Finance::saveInstallment(['sale_id' => $sale, 'due_on' => date('Y-m-d', strtotime('-1 day')), 'amount' => '400.00'], $actor, null);
    Finance::saveInstallment(['sale_id' => $sale, 'due_on' => $today, 'amount' => '500.00'], $actor, null);
    $filters = ['search' => '', 'date_from' => '', 'date_to' => '', 'page' => 1];
    $saleFilters = $filters + ['sale' => $sale];
    $before = FinanceReports::sales($saleFilters, true)['rows'][0];
    financeCheck((float) $before['overdue_total'] === 400.0, 'Only installments before today should be overdue.');

    $rejected = false;
    try {
        EducationFinance::changeUnpaidSale($student->id, $sale, ['amount' => '899.99', 'sold_on' => $today]);
    } catch (RuntimeException $exception) {
        $rejected = str_contains($exception->getMessage(), 'суммы взносов');
    }
    financeCheck($rejected, 'A sale cannot be reduced below its installment schedule.');

    EducationFinance::createPayment($student->id, ['sale_id' => $sale, 'kassa_id' => $account, 'amount' => '450.00'], $actor);
    $installments = FinanceReports::installments($saleFilters)['rows'];
    financeCheck($installments[0]['report_status'] === 'paid' && (float) $installments[1]['remaining'] === 450.0,
        'Payment must cover the earliest installment first.');
    $debt = FinanceReports::sales($saleFilters, true)['rows'][0];
    financeCheck((float) $debt['debt_total'] === 750.0 && (float) $debt['overdue_total'] === 0.0,
        'Sale debt and overdue installments must reflect the original payment once.');

    $timestamp = $today . 'T12:00';
    Finance::addMovement(['kassa_id' => $account, 'direction' => 'income', 'amount' => '200.00', 'occurred_at' => $timestamp], $actor);
    $posting = ['employee_id' => $actor, 'reason' => 'Занятия', 'occurred_at' => $timestamp];
    Finance::addStaffPosting($posting + ['kind' => 'accrual', 'amount' => '250.00'], $actor);
    Finance::addStaffPosting($posting + ['kind' => 'payout', 'amount' => '100.00', 'kassa_id' => $account], $actor);
    Finance::saveStatement([
        'kassa_id' => $account, 'reference' => 'Выписка ' . $suffix, 'period_from' => $today, 'period_to' => $today,
        'received_amount' => '650.00', 'spent_amount' => '100.00',
    ], $actor, null);

    $operations = FinanceReports::operations($filters + ['account' => $account])['metrics'];
    $balance = FinanceReports::accounts(['search' => $suffix] + $filters);
    $staff = FinanceReports::staffBalances($filters + ['employee' => $actor])['rows'][0];
    financeCheck((int) $operations['row_count'] === 3 && (float) $operations['net'] === 550.0,
        'Payments, manual postings and payouts must affect the ledger once.');
    financeCheck((float) $staff['balance'] === 150.0, 'A payout must reduce the staff balance.');
    financeCheck((float) $balance['metrics']['balance'] === 550.0, 'Account balances must match the ledger.');
    echo "PASS finance-installments-and-ledger\n";
} finally {
    $pdo->rollBack();
}
