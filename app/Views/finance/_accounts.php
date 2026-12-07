<?php

use App\Models\Finance;
use App\Models\FinanceReports;

?>
<div class="finance-accounts">
    <?php foreach ($rows as $account): ?>
        <?php $id = (int) $account['id']; $bank = $account['kind'] === 'bank'; $isOpen = $openAccount === $id; ?>
        <article class="finance-account <?= $isOpen ? 'finance-account--open' : '' ?>" id="account-<?= $id ?>">
            <header class="finance-account__head">
                <span class="metric-icon metric-icon--<?= $bank ? 'blue' : 'green' ?>"><?= icon($bank ? 'bank' : 'wallet', 21) ?></span>
                <div><h2><?= e($account['name']) ?></h2><span><?= e(Finance::ACCOUNT_KINDS[$account['kind']]) ?></span></div>
                <?php if ($account['status'] !== 'active'): ?><?= $pill('Архив') ?><?php endif; ?>
            </header>
            <?php if ($account['description']): ?><p class="finance-account__description"><?= e($account['description']) ?></p><?php endif; ?>
            <dl class="finance-account__figures">
                <div class="finance-account__balance"><dt>Баланс</dt><dd><?= e($money($account['balance'])) ?></dd></div>
                <div><dt>Приход за сегодня</dt><dd class="finance-positive"><?= e($money($account['received_today'])) ?></dd></div>
                <div><dt>Расход за сегодня</dt><dd><?= e($money($account['spent_today'])) ?></dd></div>
            </dl>
            <div class="finance-account__actions">
                <a class="button button--secondary" href="<?= e($pageUrl(['show' => $isOpen ? '' : $id], '#account-' . $id)) ?>" aria-expanded="<?= $isOpen ? 'true' : 'false' ?>">
                    <?= icon($isOpen ? 'chevron-down' : 'repeat', 16) ?> <?= $isOpen ? 'Свернуть операции' : 'Операции' ?>
                </a>
                <?= $edit(['id' => $id, 'label' => $account['name']] + array_intersect_key($account, array_flip(['name', 'description', 'status', 'kind'])), 'Редактировать кассу или счет') ?>
            </div>
            <?php if ($isOpen): ?>
                <section class="finance-account__recent" aria-label="Последние операции">
                    <h3>Последние операции</h3>
                    <?php if ($recentOperations): ?>
                        <ul>
                            <?php foreach ($recentOperations as $operation): ?>
                                <li>
                                    <span><?= e(FinanceReports::OPERATION_KINDS[$operation['kind']]) ?><small><?= e(format_date($operation['occurred_at'])) ?><?= $operation['counterparty'] ? ' · ' . e($operation['counterparty']) : '' ?></small></span>
                                    <strong class="<?= (float) $operation['signed_amount'] < 0 ? 'finance-negative' : 'finance-positive' ?>"><?= e($signedMoney($operation['signed_amount'])) ?></strong>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p>По этому счету пока нет операций.</p>
                    <?php endif; ?>
                    <?= $link('/finance/operations?account=' . $id, 'Все операции по счету') ?>
                </section>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>
