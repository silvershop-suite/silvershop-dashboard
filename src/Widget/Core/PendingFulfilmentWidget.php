<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\AbstractWidget;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\Queries\SQLSelect;

/**
 * Operational snapshot: how many orders are awaiting dispatch right now — COUNT where Status is Paid or
 * Processing. This is a current-state count (not windowed), and it is index-backed: the core Order model
 * carries a composite index with Status as its leading column.
 */
class PendingFulfilmentWidget extends AbstractWidget
{
    /**
     * Statuses that count as "awaiting fulfilment" (paid, not yet sent).
     */
    private const PENDING_STATUSES = ['Paid', 'Processing'];

    public function getIdentifier(): string
    {
        return 'pending-fulfilment';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Pending fulfilment');
    }

    public function getColumns(): int
    {
        return 4;
    }

    public function getData(DashboardContext $context): array
    {
        $placeholders = implode(',', array_fill(0, count(self::PENDING_STATUSES), '?'));

        $query = SQLSelect::create();
        $query->setSelect(['Amount' => 'COUNT("ID")']);
        $query->setFrom('"' . self::ORDER_TABLE . '"');
        $query->addWhere(['"Status" IN (' . $placeholders . ')' => self::PENDING_STATUSES]);

        $count = (int) $query->execute()->value();

        return [
            'value' => $count,
            'valueFormatted' => (string) $count,
            'previous' => 0,
            'deltaPct' => null,
            'series' => $this->pendingSeries($context),
        ];
    }

    /**
     * Sparkline trend: of the orders currently awaiting fulfilment, how many were placed on each day of
     * the selected window — i.e. the recent intake of the pending backlog. (The headline count stays a
     * live, non-windowed snapshot; this only shapes the trend line.)
     *
     * @return array<int, array{date: string, value: float}>
     */
    private function pendingSeries(DashboardContext $context): array
    {
        $placeholders = implode(',', array_fill(0, count(self::PENDING_STATUSES), '?'));
        $dateExpr = DB::get_conn()->formattedDatetimeClause('"Placed"', '%Y-%m-%d');

        $query = SQLSelect::create();
        $query->setSelect(['Day' => $dateExpr, 'Amount' => 'COUNT("ID")']);
        $query->setFrom('"' . self::ORDER_TABLE . '"');
        $query->addWhere(['"Status" IN (' . $placeholders . ')' => self::PENDING_STATUSES]);
        $query->addWhere(['"Placed" >= ?' => $context->getStart()]);
        $query->addWhere(['"Placed" <= ?' => $context->getEnd()]);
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
}
