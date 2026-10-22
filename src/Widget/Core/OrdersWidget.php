<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\AbstractWidget;

/**
 * Paid-orders count in the selected window, the delta vs the previous period, and a daily sparkline.
 * COUNT("SilverShop_Order"."ID") over orders paid in the window — the ShopSalesReport count shape.
 */
class OrdersWidget extends AbstractWidget
{
    public function getIdentifier(): string
    {
        return 'orders';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Orders');
    }

    public function getColumns(): int
    {
        return 4;
    }

    public function getData(DashboardContext $context): array
    {
        $current = $this->paidCount($context->getStart(), $context->getEnd());
        $previous = $context->isCompare()
            ? $this->paidCount($context->getPreviousStart(), $context->getPreviousEnd())
            : 0;
        $series = $this->paidDailySeries($context->getStart(), $context->getEnd(), 'orders');

        return [
            'value' => $current,
            'valueFormatted' => (string) $current,
            'previous' => $previous,
            'deltaPct' => $context->isCompare() ? $this->deltaPct((float) $current, (float) $previous) : null,
            'series' => $series,
        ];
    }
}
