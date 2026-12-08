<?php

use App\Models\FinanceReports;

$money = static fn (mixed $amount): string => number_format((float) $amount, 2, ',', "\u{202F}") . "\u{00A0}₽";
$operationDate = static fn (array $entry): string => $entry['sold_on'] ?? $entry['due_on'] ?? $entry['paid_on'];
$entries = array_merge($sales, $installments, $payments);
// Keep sales before installments when their dates match.
usort($entries, static fn (array $first, array $second): int =>
    ($operationDate($second) <=> $operationDate($first))
    ?: (isset($second['sold_on']) <=> isset($first['sold_on']))
    ?: ($second['id'] <=> $first['id'])
);
?>

<h3 class="finance-settlement__student"><?= e($studentName) ?></h3>

<dl class="finance-settlement__totals">
    <?php foreach (['charged' => 'Всего начислено', 'paid' => 'Всего оплачено', 'debt' => 'Задолженность', 'overdue' => 'Просрочено'] as $key => $label): ?>
        <div>
            <dt><?= e($label) ?></dt>
            <dd class="finance-amount <?= $key === 'overdue' && $totals[$key] > 0 ? 'finance-negative' : '' ?>"><?= e($money($totals[$key])) ?></dd>
        </div>
    <?php endforeach; ?>
</dl>

<section class="finance-settlement__section" aria-labelledby="finance-settlement-operations">
    <h3 id="finance-settlement-operations">Продажи и платежи</h3>
    <div class="finance-table-wrap finance-settlement__table">
        <table class="finance-table" aria-labelledby="finance-settlement-operations">
            <thead><tr>
                <th scope="col">Дата операции</th>
                <th scope="col" class="finance-table__numeric">Начислено</th>
                <th scope="col" class="finance-table__numeric">По графику</th>
                <th scope="col" class="finance-table__numeric">Получено</th>
                <th scope="col">Детали</th>
                <th scope="col" class="finance-table__employee">Сотрудник</th>
            </tr></thead>
            <tbody>
            <?php foreach ($entries as $entry): ?>
                <?php
                $isSale = isset($entry['sold_on']);
                $scheduled = isset($entry['due_on']);
                $overdue = ($entry['report_status'] ?? null) === 'overdue';
                $refund = ($entry['kind'] ?? null) === 'refund';
                $date = $operationDate($entry);
                $dateFormat = $isSale || $scheduled ? 'd.m.Y' : 'd.m.Y H:i';
                ?>
                <tr>
                    <td class="finance-table__date">
                        <span class="finance-table__label" aria-hidden="true">Дата операции</span>
                        <time datetime="<?= e(str_replace(' ', 'T', $date)) ?>"><?= e(format_date($date, $dateFormat)) ?></time>
                    </td>
                    <?php if ($isSale): ?>
                        <td class="finance-table__numeric">
                            <span class="finance-table__label" aria-hidden="true">Начислено</span>
                            <strong class="finance-amount"><?= e($money($entry['amount'])) ?></strong>
                            <small class="finance-settlement__amount-detail">Оплачено <span class="finance-amount"><?= e($money($entry['paid_total'])) ?></span></small>
                        </td>
                        <td class="finance-table__blank"></td>
                        <td class="finance-table__blank"></td>
                    <?php elseif ($scheduled): ?>
                        <td class="finance-table__blank"></td>
                        <td class="finance-table__numeric">
                            <span class="finance-table__label" aria-hidden="true">По графику</span>
                            <strong class="finance-amount finance-pill finance-pill--purple"><?= e($money($entry['amount'])) ?></strong>
                            <small class="finance-settlement__amount-detail">Остаток <span class="finance-amount<?= $overdue ? ' finance-negative' : '' ?>"><?= e($money($entry['remaining'])) ?></span></small>
                        </td>
                        <td class="finance-table__blank"></td>
                    <?php else: ?>
                        <td class="finance-table__blank"></td>
                        <td class="finance-table__blank"></td>
                        <td class="finance-table__numeric">
                            <span class="finance-table__label" aria-hidden="true">Получено</span>
                            <strong class="finance-amount finance-pill finance-pill--<?= $refund ? 'red' : 'green' ?>"><?= e($money($entry['signed_amount'])) ?></strong>
                        </td>
                    <?php endif; ?>
                    <td class="finance-table__service">
                        <span class="finance-table__label" aria-hidden="true">Детали</span>
                        <span class="finance-cell">
                            <?php if ($isSale): ?>
                                <strong><?= e($entry['service_name']) ?></strong>
                                <small>Продажа №<?= (int) $entry['id'] ?><?php if ($entry['contract_number']): ?> · Договор <?= e($entry['contract_number']) ?><?php endif; ?></small>
                                <?php if ($entry['status'] === 'cancelled'): ?><span class="finance-pill finance-pill--neutral">Продажа отменена</span><?php endif; ?>
                            <?php else: ?>
                                <?php if ($scheduled): ?>
                                    <strong<?= $overdue ? ' class="finance-negative"' : '' ?>><?= e(FinanceReports::PLAN_STATUSES[$entry['report_status']]) ?></strong>
                                <?php else: ?>
                                    <strong><?= e($entry['account_name']) ?></strong>
                                    <?php if ($refund): ?><small>Возврат</small><?php endif; ?>
                                <?php endif; ?>
                                <small>Продажа №<?= (int) $entry['sale_id'] ?> · <?= e($entry['service_name']) ?></small>
                            <?php endif; ?>
                            <?php if ($entry['notes']): ?><small><?= e($entry['notes']) ?></small><?php endif; ?>
                        </span>
                    </td>
                    <?php if ($scheduled): ?>
                        <td class="finance-table__blank"></td>
                    <?php else: ?>
                        <td class="finance-table__employee"><span class="finance-table__label" aria-hidden="true">Сотрудник</span><?= e($isSale ? $entry['seller_name'] : $entry['actor_name']) ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
