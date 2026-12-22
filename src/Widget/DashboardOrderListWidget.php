<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Model\Order;
use SilverStripe\ORM\DataList;

/**
 * A widget that is a list of orders on the dashboard (reference, customer, status, total, a link to the order).
 */
interface DashboardOrderListWidget extends DashboardWidget
{
    /**
     * The orders to show, in their order, already limited.
     *
     * @return DataList<Order>
     */
    public function orders(DashboardContext $context): DataList;

    /**
     * Shown when there are no orders.
     */
    public function getEmptyText(): string;
}
