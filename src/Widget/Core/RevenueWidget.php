<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\AbstractWidget;

/**
 * Hero widget: total paid revenue in the selected window, the delta vs the previous period, and a daily
 * trend series (line chart). Revenue = SUM("SilverShop_Order"."Total") over orders paid in the window —
 * the ShopSalesReport query shape.
 */
class RevenueWidget extends AbstractWidget
{
    public function getIdentifier(): string
    {
        return 'revenue';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Revenue');
    }

    public function getColumns(): int
    {
        return 12;
    }

    public function getData(DashboardContext $context): array
    {
        $current = $this->paidSum($context->getStart(), $context->getEnd());
        $previous = $context->isCompare()
            ? $this->paidSum($context->getPreviousStart(), $context->getPreviousEnd())
            : 0.0;
        $series = $this->paidDailySeries($context->getStart(), $context->getEnd(), 'revenue');

        return [
            'value' => $current,
            'valueFormatted' => $this->money($current),
            'previous' => $previous,
            'deltaPct' => $context->isCompare() ? $this->deltaPct($current, $previous) : null,
            'series' => $series,
        ];
    }
}
