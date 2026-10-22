<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\AbstractWidget;
use SilverShop\Model\Order;
use SilverStripe\Core\Config\Configurable;

/**
 * Recent activity feed: the latest placed orders (Cart excluded), newest first. This is the only baseline
 * widget that is not an aggregate — it is a bounded ORM list (limit N, no per-row queries), so it stays
 * cheap. Each row deep-links to the order's CMS edit screen when core exposes one.
 */
class RecentOrdersWidget extends AbstractWidget
{
    use Configurable;

    /**
     * How many recent orders to list.
     */
    private static int $limit = 8;

    public function getIdentifier(): string
    {
        return 'recent-orders';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Recent orders');
    }

    public function getColumns(): int
    {
        return 12;
    }

    public function getData(DashboardContext $context): array
    {
        $limit = max(1, (int) $this->config()->get('limit'));
        $hidden = array_values((array) Order::config()->get('hidden_status'));

        $orders = Order::get()->limit($limit);
        if (!empty($hidden)) {
            $orders = $orders->exclude('Status', $hidden);
        }

        $rows = [];
        foreach ($orders as $order) {
            $rows[] = [
                'reference' => (string) $order->getReference(),
                'name' => (string) $order->getName(),
                'total' => (float) $order->Total,
                'status' => (string) $order->Status,
                'statusLabel' => (string) $order->getStatusI18N(),
                'placed' => (string) $order->dbObject('Placed')->Nice(),
                'cmsLink' => $order->hasMethod('CMSEditLink') ? (string) $order->CMSEditLink() : '',
            ];
        }

        return [
            'rows' => $rows,
        ];
    }
}
