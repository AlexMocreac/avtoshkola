<?php

use App\Models\FinanceReports;

$money = static fn (mixed $amount): string => number_format((float) $amount, 2, ',', "\u{202F}") . "\u{00A0}₽";
$saleDetails = ['Продажа №' . $sale['id'] . ' от ' . format_date($sale['sold_on'], 'd.m.Y'), $sale['seller_name']];
if ($sale['contract_number']) {
    $saleDetails[] = 'Договор ' . $sale['contract_number'];
}
?>

<div class="finance-settlement__sale">
    <h3><?= e($sale['service_name']) ?></h3>
    <p><?= e($sale['student_name']) ?> · <?= e(implode(' · ', $saleDetails)) ?></p>
    <?php if ($sale['status'] === 'cancelled'): ?>
        <span class="finance-pill finance-pill--neutral">Продажа отменена</span>
    <?php endif; ?>
    <?php if ($sale['notes']): ?><p><?= e($sale['notes']) ?></p><?php endif; ?>
</div>

<dl class="finance-settlement__totals">
    <?php foreach (['charged' => 'Всего начислено', 'paid' => 'Всего оплачено', 'debt' => 'Задолженность', 'overdue' => 'Просрочено'] as $key => $label): ?>
        <div>
            <dt><?= e($label) ?></dt>
            <dd class="finance-amount <?= $key === 'overdue' && $totals[$key] > 0 ? 'finance-negative' : '' ?>"><?= e($money($totals[$key])) ?></dd>
        </div>
    <?php endforeach; ?>
</dl>

<section class="finance-settlement__section" aria-labelledby="finance-settlement-payments">
    <h3 id="finance-settlement-payments">Полученные платежи</h3>
    <?php if (!$payments): ?>
        <p>Оплат по этой продаже пока нет.</p>
    <?php else: ?>
        <div class="finance-table-wrap finance-settlement__table">
            <table class="finance-table" aria-labelledby="finance-settlement-payments">
                <thead><tr>
                    <th scope="col">Дата платежа</th>
                    <th scope="col">Касса или счет</th>
                    <th scope="col">Сотрудник</th>
                    <th scope="col" class="finance-table__numeric">Сумма</th>
                </tr></thead>
                <tbody>
                <?php foreach ($payments as $payment): ?>
                    <tr>
                        <td class="finance-table__date"><span class="finance-table__label" aria-hidden="true">Дата платежа</span><?= e(format_date($payment['paid_on'])) ?></td>
                        <td>
                            <span class="finance-table__label" aria-hidden="true">Касса или счет</span>
                            <span class="finance-cell">
                                <strong><?= e($payment['account_name']) ?></strong>
                                <?php if ($payment['kind'] === 'refund'): ?><small>Возврат</small><?php endif; ?>
                                <?php if ($payment['notes']): ?><small><?= e($payment['notes']) ?></small><?php endif; ?>
                            </span>
                        </td>
                        <td><span class="finance-table__label" aria-hidden="true">Сотрудник</span><?= e($payment['actor_name']) ?></td>
                        <td class="finance-table__numeric">
                            <span class="finance-table__label" aria-hidden="true">Сумма</span>
                            <strong class="finance-amount <?= $payment['kind'] === 'refund' ? 'finance-negative' : 'finance-positive' ?>"><?= e($money($payment['signed_amount'])) ?></strong>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="finance-settlement__section" aria-labelledby="finance-settlement-installments">
    <h3 id="finance-settlement-installments">График оплат</h3>
    <?php if (!$installments): ?>
        <p>График оплат не задан.</p>
    <?php else: ?>
        <div class="finance-table-wrap finance-settlement__table">
            <table class="finance-table" aria-labelledby="finance-settlement-installments">
                <thead><tr>
                    <th scope="col">Срок оплаты</th>
                    <th scope="col">Статус</th>
                    <th scope="col" class="finance-table__numeric">Взнос</th>
                    <th scope="col" class="finance-table__numeric">Остаток</th>
                </tr></thead>
                <tbody>
                <?php foreach ($installments as $installment): ?>
                    <?php
                    $status = $installment['report_status'];
                    $tone = match ($status) {
                        'paid' => 'green',
                        'overdue' => 'red',
                        default => 'blue',
                    };
                    ?>
                    <tr>
                        <td class="finance-table__date"><span class="finance-table__label" aria-hidden="true">Срок оплаты</span><?= e(format_date($installment['due_on'], 'd.m.Y')) ?></td>
                        <td>
                            <span class="finance-table__label" aria-hidden="true">Статус</span>
                            <span class="finance-cell">
                                <span class="finance-pill finance-pill--<?= e($tone) ?>"><i aria-hidden="true"></i><?= e(FinanceReports::PLAN_STATUSES[$status]) ?></span>
                                <?php if ($installment['notes']): ?><small><?= e($installment['notes']) ?></small><?php endif; ?>
                            </span>
                        </td>
                        <td class="finance-table__numeric"><span class="finance-table__label" aria-hidden="true">Взнос</span><span class="finance-amount"><?= e($money($installment['amount'])) ?></span></td>
                        <td class="finance-table__numeric">
                            <span class="finance-table__label" aria-hidden="true">Остаток</span>
                            <strong class="finance-amount <?= $status === 'overdue' ? 'finance-negative' : '' ?>"><?= e($money($installment['remaining'])) ?></strong>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
