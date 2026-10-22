<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\AbstractWidget;
use SilverShop\Model\Order;
use SilverStripe\ORM\Queries\SQLSelect;

/**
 * Order-status funnel for the selected window: COUNT GROUP BY Status over orders placed in the window,
 * excluding the hidden (Cart) statuses — the OrdersByStatusReport query shape. Rendered as a horizontal
 * bar; the Status GROUP BY is index-backed (Status is the composite index's leading column). Statuses
 * are presented in the core enum order, which reads as the lifecycle Unpaid → … → Complete.
 */
class OrderStatusFunnelWidget extends AbstractWidget
{
    public function getIdentifier(): string
    {
        return 'order-status-funnel';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Order status funnel');
    }

    public function getColumns(): int
    {
        return 6;
    }

    public function getData(DashboardContext $context): array
    {
        $labels = Order::get_order_status_options();
        $hidden = array_values((array) Order::config()->get('hidden_status'));

        $query = SQLSelect::create();
        $query->setSelect(['Status' => '"Status"', 'Orders' => 'COUNT(*)']);
        $query->setFrom('"' . self::ORDER_TABLE . '"');
        if (!empty($hidden)) {
            $placeholders = implode(',', array_fill(0, count($hidden), '?'));
            $query->addWhere(['"Status" NOT IN (' . $placeholders . ')' => $hidden]);
        }
        $query->addWhere('"Placed" IS NOT NULL');
        $query->addWhere(['"Placed" >= ?' => $context->getStart()]);
        $query->addWhere(['"Placed" <= ?' => $context->getEnd()]);
        $query->setGroupBy('"Status"');

        $counts = [];
        foreach ($query->execute() as $row) {
            $counts[(string) $row['Status']] = (int) $row['Orders'];
        }

        // Carts are a hidden_status with no Placed date, so they fall outside the windowed query — but
        // they're the top of the funnel. Show them first as a LIVE snapshot (how many open carts exist
        // right now), then the windowed statuses in the core enum order (0 for statuses with no orders).
        $rows = [];
        if (isset($labels['Cart'])) {
            $rows[] = [
                'status' => 'Cart',
                'label' => $labels['Cart'],
                'count' => Order::get()->filter('Status', 'Cart')->count(),
            ];
        }
        foreach ($labels as $status => $label) {
            if ($status === 'Cart' || in_array($status, $hidden, true)) {
                continue;
            }
            $rows[] = [
                'status' => $status,
                'label' => $label,
                'count' => $counts[$status] ?? 0,
            ];
        }

        return [
            'rows' => $rows,
        ];
    }
}
