<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Security\DashboardPermissionProvider;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBCurrency;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\Queries\SQLSelect;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;

/**
 * Shared base for the baseline widgets. Carries the install/permission gating, money + delta formatting,
 * the current/previous window aggregate helpers (one cheap indexed SQL query each — never an ORM list to
 * count), and the day-series helper for sparklines/charts.
 *
 * All SQL mirrors silvershop/core's own report query shapes (ShopSalesReport, BestSellersByRevenueReport,
 * OrdersByStatusReport) so the aggregates are real and already proven against the suite's test database.
 */
abstract class AbstractWidget implements DashboardWidget
{
    use Injectable;

    /**
     * The core Order table.
     */
    protected const ORDER_TABLE = 'SilverShop_Order';

    abstract public function getIdentifier(): string;

    abstract public function getTitle(): string;

    abstract public function getColumns(): int;

    abstract public function getData(DashboardContext $context): array;

    /**
     * Core baseline widgets read only silvershop/core, which is a hard dependency, so they are always
     * available. Module widgets override this with a moduleexists / class_exists guard.
     */
    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * Baseline widgets require the dashboard view permission (the same code that gates the section).
     */
    public function requiredPermission(): ?string
    {
        return DashboardPermissionProvider::ACCESS_DASHBOARD;
    }

    public function canView(?Member $member = null): bool
    {
        if (!$this->isAvailable()) {
            return false;
        }

        $permission = $this->requiredPermission();
        if ($permission === null) {
            return true;
        }

        $member = $member ?: Security::getCurrentUser();

        return Permission::checkMember($member, $permission);
    }

    /**
     * Format an amount with the shop's configured currency (single base currency for v1).
     */
    protected function money(float $amount): string
    {
        /** @var DBCurrency $field */
        $field = DBField::create_field('Currency', $amount);

        return (string) $field->Nice();
    }

    /**
     * Percentage change of current vs previous, or null when there is no previous base (render as "new").
     */
    protected function deltaPct(float $current, float $previous): ?float
    {
        if ($previous == 0.0) {
            return null;
        }

        return (($current - $previous) / abs($previous)) * 100.0;
    }

    /**
     * SUM("Total") over paid orders whose Paid date falls in [start, end]. Mirrors ShopSalesReport's
     * SUM("SilverShop_Order"."Total") on the Paid period field. Returns 0.0 on an empty range.
     */
    protected function paidSum(string $start, string $end): float
    {
        $query = SQLSelect::create();
        $query->setSelect(['Amount' => 'SUM("Total")']);
        $query->setFrom('"' . self::ORDER_TABLE . '"');
        $this->addPaidRange($query, $start, $end);

        return (float) $query->execute()->value();
    }

    /**
     * COUNT("ID") over paid orders whose Paid date falls in [start, end]. Mirrors ShopSalesReport's
     * COUNT("SilverShop_Order"."ID"). Returns 0 on an empty range.
     */
    protected function paidCount(string $start, string $end): int
    {
        $query = SQLSelect::create();
        $query->setSelect(['Amount' => 'COUNT("ID")']);
        $query->setFrom('"' . self::ORDER_TABLE . '"');
        $this->addPaidRange($query, $start, $end);

        return (int) $query->execute()->value();
    }

    /**
     * A per-day series of a metric over paid orders in [start, end], for sparklines and the hero chart.
     * Grouped by the Paid day using the DB-portable date-format clause core itself uses
     * (DB::get_conn()->formattedDatetimeClause, see ShopPeriodReport::fd()).
     *
     * @param 'revenue'|'orders' $metric
     * @return array<int, array{date: string, value: float}>
     */
    protected function paidDailySeries(string $start, string $end, string $metric): array
    {
        $dateExpr = DB::get_conn()->formattedDatetimeClause('"Paid"', '%Y-%m-%d');
        $metricExpr = $metric === 'orders' ? 'COUNT("ID")' : 'SUM("Total")';

        $query = SQLSelect::create();
        $query->setSelect(['Day' => $dateExpr, 'Amount' => $metricExpr]);
        $query->setFrom('"' . self::ORDER_TABLE . '"');
        $this->addPaidRange($query, $start, $end);
        $query->setGroupBy($dateExpr);
        $query->setOrderBy($dateExpr, 'ASC');

        $series = [];
        foreach ($query->execute() as $row) {
            $series[] = [
                'date' => (string) ($row['Day'] ?? ''),
                'value' => (float) ($row['Amount'] ?? 0),
            ];
        }

        return $series;
    }

    /**
     * Add the "paid in range" WHERE clause (Paid not null, between the inclusive bounds) to a query.
     */
    protected function addPaidRange(SQLSelect $query, string $start, string $end): void
    {
        $query->addWhere('"Paid" IS NOT NULL');
        $query->addWhere(['"Paid" >= ?' => $start]);
        $query->addWhere(['"Paid" <= ?' => $end]);
    }
}
