<?php

use App\Models\Finance;
use App\Models\FinanceReports;
use App\Models\User;

$columns = match ($section) {
    'sales' => ['date' => 'Дата продажи', 'student' => 'Курсант', 'service' => 'Услуга и договор', 'amount' => 'Сумма', 'paid' => 'Оплачено', 'status' => 'Статус', 'actions' => ''],
    'payments' => ['date' => 'Дата оплаты', 'student' => 'Курсант', 'service' => 'Услуга и договор', 'account' => 'Касса или счет', 'amount' => 'Сумма'],
    'planned-payments' => ['date' => 'Срок оплаты', 'student' => 'Курсант', 'service' => 'Услуга и договор', 'amount' => 'К оплате', 'balance' => 'Остаток', 'status' => 'Статус', 'actions' => ''],
    'debts' => ['student' => 'Курсант', 'service' => 'Услуга и договор', 'date' => 'Дата продажи', 'amount' => 'Сумма продажи', 'balance' => 'Долг', 'overdue' => 'Просрочено', 'actions' => ''],
    'bank-statements' => ['reference' => 'Выписка', 'account' => 'Банковский счет', 'period' => 'Период', 'received' => 'Приход', 'spent' => 'Расход', 'status' => 'Статус', 'actions' => ''],
    'staff-settlements' => ['employee' => 'Сотрудник', 'accrued' => 'Начислено', 'paid' => 'Выплачено', 'balance' => 'К выплате', 'actions' => ''],
    'staff-history' => ['date' => 'Дата', 'employee' => 'Сотрудник', 'kind' => 'Операция', 'reason' => 'Основание', 'actor' => 'Провел', 'amount' => 'Сумма'],
    'operations' => ['date' => 'Дата', 'account' => 'Касса или счет', 'kind' => 'Операция', 'counterparty' => 'Контрагент', 'category' => 'Статья или услуга', 'amount' => 'Сумма'],
    'sale-changes' => ['date' => 'Дата изменения', 'sale' => 'Продажа', 'actor' => 'Сотрудник', 'details' => 'Изменения'],
    'payment-categories' => ['name' => 'Наименование', 'kind' => 'Тип статьи', 'order' => 'Порядок', 'notes' => 'Примечание', 'status' => 'Статус', 'actions' => ''],
    'piecework-rates' => ['activity' => 'Тип занятий', 'employee' => 'Для кого', 'period' => 'Период', 'basis' => 'Начисление', 'amount' => 'Ставка', 'status' => 'Статус', 'actions' => ''],
};
$moneyColumns = ['amount', 'paid', 'balance', 'overdue', 'received', 'spent', 'accrued'];
$amount = static fn (mixed $value, string $tone = '', bool $signed = false): string => '<strong class="finance-amount ' . e($tone) . '">'
    . e($signed ? $signedMoney($value) : $money($value)) . '</strong>';
$stamp = static fn (string $value): string => $stack(e($dateOnly($value)), format_date($value, 'H:i'));
$student = static function (array $entry) use ($link, $stack): string {
    $subtitle = trim(implode(' · ', array_filter([$entry['group_number'] ?? '', $entry['classroom'] ?? ''])));
    if (!$subtitle && !empty($entry['counterparty']) && $entry['counterparty'] !== $entry['student_name']) {
        $subtitle = $entry['counterparty'];
    }
    return $stack($link('/education/students/' . (int) $entry['student_id'] . '#payments', $entry['student_name']), $subtitle);
};
$service = static function (array $entry) use ($link): string {
    $contractNumber = $entry['contract_number'] ?? '';
    $contractLabel = $contractNumber !== '' ? $link('/crm/contracts?search=' . rawurlencode($contractNumber) . '#contract-' . (int) $entry['contract_id'], 'Договор ' . $contractNumber) : '';
    return '<span class="finance-cell"><strong>' . e($entry['service_name'] ?: 'Без привязки к услуге') . '</strong>'
        . ($contractLabel ? '<small>' . $contractLabel . '</small>' : '') . '</span>';
};
$statusPill = static function (string $status, array $labels) use ($pill): string {
    $tone = match ($status) {
        'active', 'paid', 'reviewed' => 'green',
        'overdue' => 'red',
        'pending', 'partial', 'future' => 'amber',
        'cancelled', 'inactive', 'expired' => 'neutral',
        default => 'blue',
    };
    return $pill($labels[$status], $tone);
};
$record = static fn (array $row, string $label, array $keys): array => ['id' => (int) $row['id'], 'label' => $label]
    + array_intersect_key($row, array_flip($keys));
?>

<div class="finance-table-wrap">
    <table class="finance-table" aria-label="<?= e($pageTitle) ?>">
        <thead><tr>
            <?php foreach ($columns as $key => $label): ?>
                <th scope="col" class="<?= in_array($key, $moneyColumns, true) ? 'finance-table__numeric' : '' ?>"><?= $label !== '' ? e($label) : '<span class="sr-only">Действия</span>' ?></th>
            <?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <?php
            switch ($section) {
                case 'sales':
                    $cells = [$stack(e($dateOnly($row['sold_on'])), $row['seller_name']), $student($row), $service($row),
                        $amount($row['amount']), $amount($row['paid_total']), $statusPill($row['report_status'], FinanceReports::SALE_STATUSES),
                        $row['status'] === 'active' && !(int) $row['payment_count']
                            ? $edit($record($row, $row['service_name'] . ' · ' . $row['student_name'], ['sold_on', 'amount', 'notes']), 'Редактировать продажу') : ''];
                    break;
                case 'payments':
                    $cells = [$stamp($row['paid_on']), $student($row), $service($row), $stack(e($row['account_name']), $row['actor_name']),
                        $amount($row['signed_amount'], $row['kind'] === 'refund' ? 'finance-negative' : 'finance-positive', true)];
                    break;
                case 'planned-payments':
                    $cells = [e($dateOnly($row['due_on'])), $student($row), $service($row), $amount($row['amount']),
                        $row['report_status'] === 'cancelled' ? '—' : $amount($row['remaining'], $row['report_status'] === 'overdue' ? 'finance-negative' : ''),
                        $statusPill($row['report_status'], FinanceReports::PLAN_STATUSES),
                        $edit($record($row, $row['service_name'] . ' · ' . $row['student_name'], ['due_on', 'amount', 'notes', 'status']), 'Редактировать взнос')];
                    break;
                case 'debts':
                    $cells = [$student($row), $service($row), e($dateOnly($row['sold_on'])), $amount($row['amount']), $amount($row['debt_total']),
                        (float) $row['overdue_total'] > 0 ? $amount($row['overdue_total'], 'finance-negative') : '—',
                        $link('/finance/planned-payments?sale=' . (int) $row['id'], 'График')];
                    break;
                case 'bank-statements':
                    $period = $row['period_from'] === $row['period_to'] ? $dateOnly($row['period_from']) : $dateOnly($row['period_from']) . ' – ' . $dateOnly($row['period_to']);
                    $statementLedger = '/finance/operations?' . http_build_query(['account' => $row['kassa_id'], 'date_from' => $row['period_from'], 'date_to' => $row['period_to']]);
                    $cells = [$stack(e($row['reference']), $row['notes']), $link($statementLedger, $row['account_name']),
                        e($period), $amount($row['received_amount'], 'finance-positive'), $amount($row['spent_amount']),
                        $statusPill($row['status'], Finance::STATEMENT_STATUSES),
                        $edit($record($row, $row['reference'] . ' · ' . $row['account_name'], ['kassa_id', 'reference', 'period_from', 'period_to', 'received_amount', 'spent_amount', 'status', 'notes']), 'Редактировать выписку')];
                    break;
                case 'staff-settlements':
                    $role = User::ROLES[$row['role']] ?? $row['role'];
                    $payout = $activeAccounts && (float) $row['balance'] > 0
                        ? '<button class="button button--secondary finance-payout" type="button" data-dialog-open="finance-editor" data-finance-payout="' . (int) $row['id'] . '">Выплатить</button>' : '';
                    $cells = [$stack($link('/finance/staff-history?employee=' . (int) $row['id'], $row['employee_name']), $role),
                        $amount($row['accrued']), $amount($row['paid']), $amount($row['balance'], (float) $row['balance'] > 0 ? 'finance-highlight' : ''), $payout];
                    break;
                case 'staff-history':
                    $cells = [$stamp($row['occurred_at']), $link('/finance/staff-settlements?employee=' . (int) $row['employee_id'], $row['employee_name']),
                        $pill(Finance::STAFF_KINDS[$row['kind']], $row['kind'] === 'accrual' ? 'blue' : 'green'),
                        $stack(e($row['reason']), $row['notes'] ?: $row['account_name']), e($row['actor_name']), $amount($row['amount'])];
                    break;
                case 'operations':
                    $isIncome = (float) $row['signed_amount'] >= 0;
                    $counterparty = $row['counterparty'] ?: '—';
                    $cells = [$stack(e(format_date($row['occurred_at'])), $row['actor_name']), e($row['account_name']),
                        $pill(FinanceReports::OPERATION_KINDS[$row['kind']], $isIncome ? 'green' : 'amber'),
                        $stack($row['student_id'] ? $link('/education/students/' . (int) $row['student_id'] . '#payments', $counterparty) : e($counterparty), $row['notes']),
                        e($row['category_name'] ?: '—'), $amount($row['signed_amount'], $isIncome ? 'finance-positive' : 'finance-negative', true)];
                    break;
                case 'sale-changes':
                    $details = json_decode($row['details'], true);
                    $diff = [];
                    foreach (($details['changes'] ?? []) as $change) {
                        if (!is_array($change) || !isset($change['field'], $change['from'], $change['to'])) continue;
                        $values = [];
                        foreach (['from', 'to'] as $side) {
                            $value = $change[$side];
                            $values[] = match (true) {
                                $change['field'] === 'Сумма' && is_numeric($value) => $money($value),
                                $change['field'] === 'Дата продажи' && Finance::date($value) !== null => $dateOnly($value),
                                default => $value,
                            };
                        }
                        $diff[] = '<li><b>' . e($change['field']) . '</b><span>' . e($values[0]) . ' → ' . e($values[1]) . '</span></li>';
                    }
                    $saleLabel = $row['service_name'] ?: ($row['sale_id'] ? 'Продажа №' . $row['sale_id'] : 'Продажа');
                    $sale = $row['sale_id'] ? $link('/finance/sales?sale=' . (int) $row['sale_id'], $saleLabel) : e($saleLabel);
                    $saleDetail = trim(implode(' · ', array_filter([$row['student_name'], $row['sold_on'] ? $dateOnly($row['sold_on']) : ''])));
                    $changeLabel = FinanceReports::SALE_CHANGES[$row['action_key']];
                    $cells = [$stamp($row['created_at']), $stack($sale, $saleDetail), e($row['actor_name']),
                        $pill($changeLabel, $row['action_key'] === 'student.sale_deleted' ? 'neutral' : 'blue')
                            . ($diff ? '<ul class="finance-diff">' . implode('', $diff) . '</ul>'
                                : ($row['action_key'] === 'student.sale_linked' && $row['contract_number'] ? '<small class="table-subline">Договор ' . e($row['contract_number']) . '</small>' : ''))];
                    break;
                case 'payment-categories':
                    $cells = [$stack(e($row['name'])), $pill(Finance::DIRECTIONS[$row['direction']], $row['direction'] === 'income' ? 'green' : 'amber'),
                        (string) (int) $row['sort_order'], e($row['notes'] ?: '—'), $statusPill($row['status'], Finance::RECORD_STATUSES),
                        $edit($record($row, $row['name'], ['name', 'direction', 'sort_order', 'notes', 'status']), 'Редактировать статью')];
                    break;
                case 'piecework-rates':
                    $period = $row['starts_on'] || $row['ends_on'] ? trim(($row['starts_on'] ? 'С ' . $dateOnly($row['starts_on']) : '')
                        . ($row['ends_on'] ? ' по ' . $dateOnly($row['ends_on']) : '')) : 'Без ограничения';
                    $cells = [$stack(e(Finance::RATE_ACTIVITIES[$row['activity']]), $row['notes']),
                        $stack(e($row['employee_name'] ?: ($row['qualification'] ? 'По квалификации' : 'Все сотрудники')), $row['qualification']),
                        e($period), e(Finance::RATE_BASES[$row['rate_basis']]),
                        $row['rate_basis'] === 'percent' ? '<strong class="finance-amount">' . e($number($row['amount']) . ' %') . '</strong>' : $amount($row['amount']),
                        $statusPill($row['report_status'], FinanceReports::RATE_STATUSES),
                        $edit($record($row, Finance::RATE_ACTIVITIES[$row['activity']], ['activity', 'employee_id', 'qualification', 'rate_basis', 'amount', 'starts_on', 'ends_on', 'status', 'notes']), 'Редактировать ставку')];
                    break;
            }
            ?>
            <tr <?= $section === 'sales' ? 'data-finance-sale-row' : '' ?>>
                <?php foreach (array_keys($columns) as $index => $key): ?>
                    <?php $classes = 'finance-table__' . $key . (in_array($key, $moneyColumns, true) ? ' finance-table__numeric' : ''); ?>
                    <td class="<?= e($classes) ?><?= $cells[$index] === '' ? ' finance-table__blank' : '' ?>">
                        <?php if ($columns[$key] !== ''): ?><span class="finance-table__label" aria-hidden="true"><?= e($columns[$key]) ?></span><?php endif; ?>
                        <?php if ($section === 'sales' && $key === 'date'): ?>
                            <label class="finance-sale-selection">
                                <input type="radio" name="finance_sale" value="<?= (int) $row['id'] ?>"
                                    aria-label="<?= e('Выбрать продажу №' . $row['id'] . ' · ' . $row['student_name'] . ' · ' . $row['service_name']) ?>"
                                    data-finance-sale-select
                                    data-profile-url="<?= e(url('/finance/sales/' . (int) $row['id'] . '/profile')) ?>"
                                    data-settlements-url="<?= e(url('/finance/sales/' . (int) $row['id'] . '/settlements')) ?>">
                                <?= $cells[$index] ?>
                            </label>
                        <?php else: ?>
                            <?= $cells[$index] ?>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
