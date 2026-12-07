<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Response;
use App\Core\View;
use App\Models\EducationFinance;
use App\Models\Finance;
use App\Models\FinanceReports;
use App\Models\StudentProfile;
use App\Models\StudyClass;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

final class FinanceController
{
    private const SALES_PERIODS = [
        '' => 'За всё время',
        'today' => 'За сегодня',
        'week' => 'С начала недели',
        'month' => 'С начала месяца',
        'quarter' => 'С начала квартала',
        'year' => 'С начала года',
        'custom' => 'Произвольный период',
    ];

    public function index(string $section): void
    {
        $user = Auth::requireFinanceAccess();
        $sections = finance_sections();
        if (!isset($sections[$section])) {
            $this->notFound();
        }

        $types = match ($section) {
            'payments' => array_intersect_key(FinanceReports::OPERATION_KINDS, array_flip(['payment', 'refund'])),
            'operations' => FinanceReports::OPERATION_KINDS,
            'staff-history' => Finance::STAFF_KINDS,
            'sale-changes' => FinanceReports::SALE_CHANGES,
            'accounts' => Finance::ACCOUNT_KINDS,
            'payment-categories' => Finance::DIRECTIONS,
            'piecework-rates' => Finance::RATE_ACTIVITIES,
            default => [],
        };
        $statuses = match ($section) {
            'sales' => FinanceReports::SALE_STATUSES,
            'planned-payments' => FinanceReports::PLAN_STATUSES,
            'debts' => FinanceReports::DEBT_STATUSES,
            'bank-statements' => Finance::STATEMENT_STATUSES,
            'staff-settlements' => ['due' => 'К выплате', 'clear' => 'Расчет завершен'],
            'accounts', 'payment-categories' => Finance::RECORD_STATUSES,
            'piecework-rates' => FinanceReports::RATE_STATUSES,
            default => [],
        };
        $dateLabel = match ($section) {
            'sales' => 'Период продаж',
            'debts' => 'Дата продажи',
            'payments' => 'Дата оплаты',
            'planned-payments' => 'Срок оплаты',
            'bank-statements' => 'Период выписки',
            'operations', 'staff-history' => 'Дата операции',
            'sale-changes' => 'Дата изменения',
            default => null,
        };
        $hasAccountFilter = in_array($section, ['payments', 'operations', 'bank-statements'], true);
        $hasStaffFilter = in_array($section, ['staff-history', 'staff-settlements', 'piecework-rates'], true);
        $supportsSaleFilter = in_array($section, ['sales', 'payments', 'planned-payments', 'debts', 'sale-changes'], true);
        $type = self::query('type');
        $status = self::query('status');
        $filters = [
            'search' => mb_substr(self::query('search'), 0, 160),
            'date_from' => $dateLabel ? Finance::date(self::query('date_from')) ?? '' : '',
            'date_to' => $dateLabel ? Finance::date(self::query('date_to')) ?? '' : '',
            'type' => isset($types[$type]) ? $type : '',
            'status' => isset($statuses[$status]) ? $status : '',
            'account' => $hasAccountFilter ? self::id(self::query('account')) ?? '' : '',
            'employee' => $hasStaffFilter ? self::id(self::query('employee')) ?? '' : '',
            'sale' => $supportsSaleFilter ? self::id(self::query('sale')) ?? '' : '',
            'page' => self::id(self::query('page')) ?? 1,
        ];
        if ($section === 'sales') {
            $period = self::query('period');
            if (!isset($_GET['period']) || !isset(self::SALES_PERIODS[$period])) {
                $period = $filters['date_from'] !== '' || $filters['date_to'] !== '' ? 'custom' : '';
            }
            $filters['period'] = $period;
            if ($period !== 'custom') {
                $filters['date_from'] = '';
                $filters['date_to'] = '';
            }
        }
        $report = match ($section) {
            'sales' => FinanceReports::sales(self::salesDateRange($filters)),
            'payments' => FinanceReports::payments($filters),
            'planned-payments' => FinanceReports::installments($filters),
            'debts' => FinanceReports::sales($filters, true),
            'bank-statements' => FinanceReports::statements($filters),
            'staff-settlements' => FinanceReports::staffBalances($filters),
            'staff-history' => FinanceReports::staffHistory($filters),
            'operations' => FinanceReports::operations($filters),
            'sale-changes' => FinanceReports::saleChanges($filters),
            'accounts' => FinanceReports::accounts($filters),
            'payment-categories' => FinanceReports::categories($filters),
            'piecework-rates' => FinanceReports::rates($filters),
        };
        $accounts = $hasAccountFilter || $section === 'staff-settlements' ? FinanceReports::accountOptions() : [];
        if ($section === 'bank-statements') {
            $accounts = array_filter($accounts, static fn (array $account): bool => $account['kind'] === 'bank');
        }
        $openAccount = null;
        $recentOperations = [];
        if ($section === 'accounts' && ($openId = self::id(self::query('show')))) {
            foreach ($report['rows'] as $account) {
                if ((int) $account['id'] === $openId) {
                    $openAccount = $openId;
                    $recentOperations = FinanceReports::recentOperations($openId);
                    break;
                }
            }
        }

        View::render('finance/index', $report + [
            'pageTitle' => $sections[$section][0],
            'pageEyebrow' => 'Финансы',
            'currentUser' => $user,
            'section' => $section,
            'sectionIcon' => $sections[$section][1],
            'filters' => $filters,
            'dateLabel' => $dateLabel,
            'salesPeriods' => $section === 'sales' ? self::SALES_PERIODS : [],
            'typeOptions' => $types,
            'statusOptions' => $statuses,
            'hasAccountFilter' => $hasAccountFilter,
            'hasStaffFilter' => $hasStaffFilter,
            'accountOptions' => $accounts,
            'employeeOptions' => $hasStaffFilter ? FinanceReports::staffOptions() : [],
            'categoryOptions' => in_array($section, ['operations', 'staff-settlements'], true) ? FinanceReports::categoryOptions() : [],
            'saleOptions' => $section === 'planned-payments' ? FinanceReports::planSales($filters['sale'] ?: null) : [],
            'openAccount' => $openAccount,
            'recentOperations' => $recentOperations,
        ]);
    }

    public function saleProfile(string $key): void
    {
        $user = Auth::requireFinanceAccess();
        $saleId = self::id($key);
        $studentId = $saleId === null ? null : FinanceReports::saleStudentId($saleId);
        if ($studentId === null) {
            Response::json(['ok' => false, 'message' => 'Продажа не найдена.'], 404);
        }
        if (!$user->canViewStudent($studentId)) {
            Response::json(['ok' => false, 'message' => 'Карточка курсанта недоступна.'], 403);
        }
        $student = StudentProfile::find($studentId);
        if ($student === null) {
            Response::json(['ok' => false, 'message' => 'Курсант не найден.'], 404);
        }

        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        View::render('finance/_sale_profile_details', [
            'student' => $student,
            'class' => StudyClass::currentForStudent($studentId),
        ], null);
    }

    public function saleSettlements(string $key): void
    {
        Auth::requireFinanceAccess();
        $id = self::id($key);
        $settlements = $id === null ? null : FinanceReports::saleSettlements($id);
        if ($settlements === null) {
            Response::json(['ok' => false, 'message' => 'Продажа не найдена.'], 404);
        }

        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        View::render('finance/_sale_settlement_details', $settlements, null);
    }

    public function save(string $section, ?string $key = null): void
    {
        $user = Auth::requireFinanceAccess();
        $id = $key === null ? null : self::id($key);
        $messages = [
            'sales' => 'Продажа обновлена.',
            'planned-payments' => 'Планируемая оплата сохранена.',
            'bank-statements' => 'Банковская выписка сохранена.',
            'staff-settlements' => 'Расчет с сотрудником проведен.',
            'operations' => 'Финансовая операция проведена.',
            'accounts' => 'Касса или счет сохранены.',
            'payment-categories' => 'Статья платежей сохранена.',
            'piecework-rates' => 'Ставка сохранена.',
        ];
        if (!isset($messages[$section]) || ($key !== null && $id === null)
            || ($section === 'sales' && $id === null)
            || (in_array($section, ['operations', 'staff-settlements'], true) && $id !== null)) {
            $this->notFound();
        }

        $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        Csrf::enforce($isAjax);
        $error = null;
        try {
            match ($section) {
                'sales' => EducationFinance::changeUnpaidSale(null, $id, $_POST, $user),
                'planned-payments' => Finance::saveInstallment($_POST, $user->id, $id),
                'bank-statements' => Finance::saveStatement($_POST, $user->id, $id),
                'staff-settlements' => Finance::addStaffPosting($_POST, $user->id),
                'operations' => Finance::addMovement($_POST, $user->id),
                'accounts' => Finance::saveAccount($_POST, $user, $id),
                'payment-categories' => Finance::saveCategory($_POST, $user->id, $id),
                'piecework-rates' => Finance::saveRate($_POST, $user->id, $id),
            };
        } catch (PDOException $exception) {
            $duplicate = [
                'accounts' => 'Касса или счет с таким названием уже есть.',
                'payment-categories' => 'Статья с таким названием уже есть в выбранном типе.',
                'bank-statements' => 'Выписка с таким номером за этот период уже есть.',
            ];
            $error = (int) ($exception->errorInfo[1] ?? 0) === 1062
                ? ($duplicate[$section] ?? 'Такая запись уже существует.') : 'Не удалось сохранить запись. Попробуйте еще раз.';
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
        $scope = match ($section) {
            'sales', 'planned-payments' => 'sale',
            'operations', 'bank-statements' => 'account',
            'staff-settlements' => 'employee',
            default => null,
        };
        $scopeValue = $_POST['_scope'] ?? '';
        $scopeId = $scope && is_string($scopeValue) ? self::id($scopeValue) : null;
        $destination = '/finance/' . $section . ($scopeId ? '?' . $scope . '=' . $scopeId : '');
        if ($error !== null && $isAjax) {
            Response::json(['ok' => false, 'message' => $error], 422);
        }
        Flash::set($error === null ? 'success' : 'error', $error ?? $messages[$section]);
        if ($isAjax) {
            Response::json(['ok' => true, 'redirect' => url($destination)]);
        }
        Response::redirect($destination);
    }

    private static function salesDateRange(array $filters): array
    {
        $period = $filters['period'];
        if ($period === '' || $period === 'custom') {
            return $filters;
        }

        $today = new DateTimeImmutable('today');
        $year = (int) $today->format('Y');
        $quarterStartMonth = 1 + 3 * intdiv((int) $today->format('n') - 1, 3);
        $start = match ($period) {
            'today' => $today,
            'week' => $today->modify('monday this week'),
            'month' => $today->modify('first day of this month'),
            'quarter' => $today->setDate($year, $quarterStartMonth, 1),
            'year' => $today->setDate($year, 1, 1),
        };
        $filters['date_from'] = $start->format('Y-m-d');
        $filters['date_to'] = $today->format('Y-m-d');
        return $filters;
    }

    private static function query(string $key): string
    {
        return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
    }

    private static function id(string $value): ?int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }

    private function notFound(): never
    {
        http_response_code(404);
        View::render('errors/404', ['pageTitle' => 'Страница не найдена'], 'layouts/auth');
        exit;
    }
}
