<form class="finance-filters" method="get" action="<?= e(url($path)) ?>" aria-label="Фильтры">
    <?php if ($filters['sale']): ?><input type="hidden" name="sale" value="<?= (int) $filters['sale'] ?>"><?php endif; ?>
    <label class="finance-filter finance-filter--search">
        <span>Поиск</span>
        <span class="search-field"><?= icon('search', 17) ?><input type="search" name="search" value="<?= e($filters['search']) ?>" placeholder="<?= e($searchHint) ?>" maxlength="160"></span>
    </label>
    <?php if ($hasAccountFilter && $accountOptions): ?>
        <label class="finance-filter">
            <span><?= $section === 'bank-statements' ? 'Банковский счет' : 'Касса или счет' ?></span>
            <select name="account">
                <option value="">Все</option>
                <?php foreach ($accountOptions as $account): ?>
                    <option value="<?= (int) $account['id'] ?>" <?= (int) $account['id'] === $filters['account'] ? 'selected' : '' ?>><?= e($account['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    <?php endif; ?>
    <?php if ($hasStaffFilter && $employeeOptions): ?>
        <label class="finance-filter">
            <span>Сотрудник</span>
            <select name="employee">
                <option value="">Все</option>
                <?php foreach ($employeeOptions as $employee): ?>
                    <option value="<?= (int) $employee['id'] ?>" <?= (int) $employee['id'] === $filters['employee'] ? 'selected' : '' ?>><?= e($employee['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    <?php endif; ?>
    <?php foreach (['type' => ['Тип', $typeOptions], 'status' => ['Статус', $statusOptions]] as $key => [$label, $options]): ?>
        <?php if (!$options) continue; ?>
        <label class="finance-filter">
            <span><?= e($label) ?></span>
            <select name="<?= e($key) ?>">
                <option value="">Все</option>
                <?php foreach ($options as $value => $title): ?>
                    <option value="<?= e($value) ?>" <?= $filters[$key] === $value ? 'selected' : '' ?>><?= e($title) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    <?php endforeach; ?>
    <?php if ($salesPeriods): ?>
        <label class="finance-filter finance-filter--sales-period">
            <span><?= e($dateLabel) ?></span>
            <select name="period" data-finance-sales-period>
                <?php foreach ($salesPeriods as $value => $title): ?>
                    <option value="<?= e($value) ?>" <?= $filters['period'] === $value ? 'selected' : '' ?>><?= e($title) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    <?php endif; ?>
    <?php if ($dateLabel): ?>
        <fieldset class="finance-filter-period" <?= !$salesPeriods ? '' : 'data-finance-sales-dates' ?> <?= $salesPeriods && $filters['period'] !== 'custom' ? 'hidden disabled' : '' ?>>
            <legend><?= e($salesPeriods ? 'Даты продаж' : $dateLabel) ?></legend>
            <label><span class="sr-only">С</span><input type="date" name="date_from" min="1000-01-01" max="9999-12-31" value="<?= e($filters['date_from']) ?>"></label>
            <span aria-hidden="true">–</span>
            <label><span class="sr-only">По</span><input type="date" name="date_to" min="1000-01-01" max="9999-12-31" value="<?= e($filters['date_to']) ?>"></label>
        </fieldset>
    <?php endif; ?>
    <div class="finance-filter-actions">
        <button class="button button--secondary" type="submit">Найти</button>
        <?php if ($query): ?>
            <a class="icon-button" href="<?= e(url($path)) ?>" title="Сбросить фильтры" aria-label="Сбросить фильтры"><?= icon('x', 17) ?></a>
        <?php endif; ?>
    </div>
    <?php if ($filters['sale']): ?>
        <div class="finance-filter-scope"><?= $pill('Продажа №' . $filters['sale'], 'blue') ?></div>
    <?php endif; ?>
</form>
