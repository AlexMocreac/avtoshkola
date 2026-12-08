<?php

use App\Models\FinanceReports;
use App\Models\User;

$path = '/finance/' . $section;
$query = array_filter($filters, static fn ($value, $key): bool => $value !== '' && $key !== 'page', ARRAY_FILTER_USE_BOTH);
$pageUrl = static function (array $changes = [], string $fragment = '') use ($query, $path, $page): string {
    $params = array_filter(array_replace($query + ['page' => $page > 1 ? $page : ''], $changes), static fn ($value): bool => $value !== '');
    return url($path . ($params ? '?' . http_build_query($params) : '') . $fragment);
};
$number = static fn (mixed $amount): string => number_format((float) $amount, 2, ',', "\u{202F}");
$money = static fn (mixed $amount): string => $number($amount) . "\u{00A0}₽";
$signedMoney = static fn (mixed $amount): string => ((float) $amount > 0 ? '+' : '') . $money($amount);
$dateOnly = static fn (?string $value): string => format_date($value, 'd.m.Y');
$pill = static function (string $label, string $tone = 'neutral'): string {
    return '<span class="finance-pill finance-pill--' . e($tone) . '"><i aria-hidden="true"></i>' . e($label) . '</span>';
};
$stack = static function (string $main, ?string $detail = null): string {
    return '<span class="finance-cell"><strong>' . $main . '</strong>' . ($detail ? '<small>' . e($detail) . '</small>' : '') . '</span>';
};
$link = static fn (string $target, string $label): string => '<a class="finance-link" href="' . e(url($target)) . '">' . e($label) . '</a>';
$edit = static fn (array $record, string $label): string => '<button class="icon-button finance-edit" type="button" aria-label="' . e($label)
    . '" title="' . e($label) . '" data-dialog-open="finance-editor" data-finance-record="'
    . e(json_encode($record, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) . '">' . icon('edit', 16) . '</button>';

[$description, $searchHint, $emptyTitle, $emptyText] = match ($section) {
    'sales' => ['Реестр услуг, проданных курсантам по договорам.', 'Курсант, услуга или договор', 'Продаж пока нет', 'Продайте услугу в карточке курсанта, чтобы она появилась в реестре.'],
    'payments' => ['Платежи, проведенные по карточкам курсантов.', 'Курсант, услуга или касса', 'Оплат пока нет', 'Принятые в карточках курсантов платежи появятся в этом журнале.'],
    'planned-payments' => ['Платежи, привязанные к продаже, погашают взносы по очереди, с самой ранней даты.', 'Курсант, услуга или договор', 'График оплат пока пуст', 'Добавьте взнос по продаже с непогашенным остатком.'],
    'debts' => ['Долг рассчитывается по оплатам, привязанным к продаже. Просрочка определяется по графику взносов.', 'Курсант, услуга или договор', 'Задолженностей нет', 'Все действующие продажи оплачены или еще не оформлены.'],
    'bank-statements' => ['Сводные суммы банковских выписок для сверки с операциями по счетам.', 'Номер выписки или счет', 'Банковских выписок пока нет', 'Добавьте в реестр выписку по банковскому счету.'],
    'staff-settlements' => ['Начисления, выплаты и остаток к выплате по каждому сотруднику.', 'Имя или фамилия', 'Сотрудников пока нет', 'Сотрудники появятся здесь после создания учетных записей.'],
    'staff-history' => ['Проведенные начисления и выплаты с основанием для каждой операции.', 'Сотрудник или основание', 'Расчетов пока нет', 'Проведите начисление или выплату в расчетах с сотрудниками.'],
    'operations' => ['Поступления и списания по кассам и банковским счетам.', 'Касса, статья или контрагент', 'Операций пока нет', 'Платежи курсантов, выплаты и ручные операции появятся здесь.'],
    'sale-changes' => ['Обновления и отмены продаж, а также привязки к договорам.', 'Курсант, услуга или сотрудник', 'Изменений продаж пока нет', 'Записи появятся после изменения продажи в реестре или в карточке курсанта.'],
    'accounts' => ['Остатки и движение средств по кассам и банковским счетам.', 'Название или описание', 'Касс и счетов пока нет', 'Добавьте кассу или банковский счет для учета платежей.'],
    'payment-categories' => ['Справочник статей доходов и расходов для финансовых операций.', 'Название или примечание', 'Статей платежей пока нет', 'Добавьте статью дохода или расхода, чтобы выбирать ее при проведении операции.'],
    'piecework-rates' => ['Справочник ставок за занятия по теории и вождению.', 'Сотрудник или квалификация', 'Ставок пока нет', 'Добавьте фиксированную или процентную ставку.'],
};

$summaryCards = match ($section) {
    'sales' => [['sold', 'Сумма продаж', 'trend'], ['paid', 'Оплачено', 'receipt', 'green'], ['debt', 'К оплате', 'clock']],
    'payments' => [['received', 'Принято оплат', 'receipt', 'green'], ['spent', 'Возвращено', 'repeat'], ['net', 'Итого', 'wallet']],
    'planned-payments' => [['planned', 'По графику', 'calendar'], ['open', 'Осталось принять', 'wallet'], ['overdue', 'Просрочено', 'clock', 'red']],
    'debts' => [['debt', 'Общий долг', 'wallet'], ['overdue', 'Просроченный долг', 'clock', 'red'], ['sold', 'Сумма продаж', 'trend']],
    'bank-statements' => [['received', 'Поступления по выпискам', 'trend', 'green'], ['spent', 'Списания по выпискам', 'wallet'], ['pending', 'К сверке', 'clock', 'blue', true]],
    'staff-settlements' => [['balance', 'К выплате', 'wallet'], ['accrued', 'Начислено', 'users'], ['paid', 'Выплачено', 'check', 'green']],
    'staff-history' => [['accrued', 'Начислено', 'users'], ['paid', 'Выплачено', 'check', 'green']],
    'operations' => [['net', 'Движение средств', 'wallet'], ['received', 'Приход', 'trend', 'green'], ['spent', 'Расход', 'repeat', 'red']],
    'accounts' => [['balance', 'Баланс по операциям', 'wallet'], ['received', 'Приход за сегодня', 'trend', 'green'], ['spent', 'Расход за сегодня', 'repeat', 'red']],
    'payment-categories' => [['income', 'Статьи доходов', 'trend', 'green', true], ['expense', 'Статьи расходов', 'tag', 'blue', true]],
    default => [],
};

$activeAccounts = array_filter($accountOptions, static fn (array $account): bool => $account['status'] === 'active');
$activeEmployees = array_filter($employeeOptions, static fn (array $employee): bool => $employee['status'] !== User::STATUS_DELETED);
$createLabel = match ($section) {
    'planned-payments' => $saleOptions ? 'Добавить взнос' : null,
    'bank-statements' => $accountOptions ? 'Добавить выписку' : null,
    'staff-settlements' => $activeEmployees ? 'Начислить' : null,
    'operations' => $activeAccounts ? 'Добавить операцию' : null,
    'accounts' => 'Добавить кассу или счет',
    'payment-categories' => 'Добавить статью',
    'piecework-rates' => 'Добавить ставку',
    default => null,
};
$actionLink = match (true) {
    $section === 'sales', $section === 'payments' => ['/education/students', 'Карточки курсантов', 'users'],
    $section === 'staff-history' => ['/finance/staff-settlements', 'Расчеты с сотрудниками', 'users'],
    $section === 'staff-settlements' => ['/finance/staff-history', 'История расчетов', 'history'],
    in_array($section, ['bank-statements', 'operations'], true) && !$createLabel => ['/finance/accounts', 'Кассы и счета', 'wallet'],
    $section === 'planned-payments' && !$createLabel && !$filters['sale'] => ['/finance/debts', 'Задолженности', 'clock'],
    default => null,
};
$rowCount = (int) $metrics['row_count'];
?>

<div class="finance-page">
    <section class="finance-intro reveal" aria-label="Действия в разделе">
        <p><?= e($description) ?></p>
        <?php if ($actionLink || $createLabel): ?>
            <div class="finance-intro__actions">
                <?php if ($actionLink): ?>
                    <a class="button button--secondary" href="<?= e(url($actionLink[0])) ?>"><?= icon($actionLink[2], 17) ?> <?= e($actionLink[1]) ?></a>
                <?php endif; ?>
                <?php if ($createLabel): ?>
                    <button class="button button--primary" type="button" data-dialog-open="finance-editor"><?= icon('plus', 18) ?> <?= e($createLabel) ?></button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($summaryCards): ?>
        <dl class="finance-metrics reveal">
            <?php foreach ($summaryCards as $index => $card): ?>
                <?php [$key, $label, $metricIcon] = $card; $tone = $card[3] ?? 'blue'; ?>
                <div class="panel finance-metric <?= $index === 0 ? 'finance-metric--primary' : '' ?>">
                    <dt><?= e($label) ?></dt>
                    <dd><?= e(!empty($card[4]) ? number_format((int) $metrics[$key], 0, '', ' ') : $money($metrics[$key])) ?></dd>
                    <span class="metric-icon metric-icon--<?= e($tone) ?>" aria-hidden="true"><?= icon($metricIcon, 20) ?></span>
                </div>
            <?php endforeach; ?>
        </dl>
    <?php endif; ?>

    <section class="panel finance-register reveal" aria-label="<?= e($pageTitle) ?>" <?= $section === 'sales' ? 'data-finance-sales' : '' ?>>
        <?php require __DIR__ . '/_filters.php'; ?>
        <?php if ($section === 'sales'): ?>
            <div class="finance-sale-actions" role="group" aria-label="Действия с выбранной продажей">
                <button class="button button--secondary" type="button" data-finance-sale-profile data-dialog-open="finance-sale-profile" aria-haspopup="dialog" disabled><?= icon('user', 17) ?> Показать профиль</button>
                <button class="button button--primary" type="button" data-finance-sale-settlements data-dialog-open="finance-sale-settlements" aria-haspopup="dialog" disabled><?= icon('receipt', 17) ?> Расчеты</button>
            </div>
        <?php endif; ?>
        <?php if (!$rows): ?>
            <div class="empty-state finance-empty">
                <span><?= icon($sectionIcon, 27) ?></span>
                <h2><?= e($query ? 'По фильтрам ничего не найдено' : $emptyTitle) ?></h2>
                <p><?= e($query ? 'Измените условия поиска или сбросьте фильтры.' : $emptyText) ?></p>
                <?php if ($query): ?><a class="button button--secondary" href="<?= e(url($path)) ?>">Сбросить фильтры</a><?php endif; ?>
            </div>
        <?php elseif ($section === 'accounts'): ?>
            <?php require __DIR__ . '/_accounts.php'; ?>
        <?php else: ?>
            <?php require __DIR__ . '/_table.php'; ?>
        <?php endif; ?>
        <?php if ($rowCount): ?>
            <footer class="finance-register__footer">
                <span>Записи <?= ($page - 1) * FinanceReports::PAGE_SIZE + 1 ?>–<?= min($page * FinanceReports::PAGE_SIZE, $rowCount) ?> из <?= $rowCount ?></span>
                <?php if ($pages > 1): ?>
                    <nav class="finance-pagination" aria-label="Страницы реестра">
                        <?php if ($page > 1): ?>
                            <a class="icon-button" href="<?= e($pageUrl(['page' => $page - 1])) ?>" aria-label="Предыдущая страница"><?= icon('chevron-left', 18) ?></a>
                        <?php endif; ?>
                        <span><?= $page ?> / <?= $pages ?></span>
                        <?php if ($page < $pages): ?>
                            <a class="icon-button" href="<?= e($pageUrl(['page' => $page + 1])) ?>" aria-label="Следующая страница"><?= icon('chevron-right', 18) ?></a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </footer>
        <?php endif; ?>
    </section>

    <?php if ($section === 'sales'): ?>
        <?php foreach ([
            'finance-sale-profile' => ['Профиль курсанта', 'finance-sale-profile'],
            'finance-sale-settlements' => ['Расчеты по курсанту', 'finance-settlement'],
        ] as $dialogId => [$dialogTitle, $dialogClass]): ?>
            <dialog class="modal <?= e($dialogClass) ?>" id="<?= e($dialogId) ?>" aria-labelledby="<?= e($dialogId) ?>-title">
                <div class="modal__surface">
                    <header class="modal__header">
                        <h2 id="<?= e($dialogId) ?>-title"><?= e($dialogTitle) ?></h2>
                        <button class="icon-button modal__close" type="button" data-dialog-close aria-label="Закрыть"><?= icon('x', 19) ?></button>
                    </header>
                    <div class="modal__body">
                        <p class="finance-sale-dialog__status" data-finance-sale-dialog-status role="status"></p>
                        <div class="<?= e($dialogClass) ?>__details" data-finance-sale-dialog-details></div>
                    </div>
                    <footer class="modal__footer">
                        <button class="button button--secondary" type="button" data-dialog-close>Закрыть</button>
                    </footer>
                </div>
            </dialog>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php require __DIR__ . '/_editor.php'; ?>
</div>
