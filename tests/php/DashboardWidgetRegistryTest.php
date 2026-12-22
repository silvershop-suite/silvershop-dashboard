<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Tests;

use SilverShop\Dashboard\Widget\Core\AverageOrderValueWidget;
use SilverShop\Dashboard\Widget\Core\OrderStatusFunnelWidget;
use SilverShop\Dashboard\Widget\Core\OrdersWidget;
use SilverShop\Dashboard\Widget\Core\PendingFulfilmentWidget;
use SilverShop\Dashboard\Widget\Core\RecentOrdersWidget;
use SilverShop\Dashboard\Widget\Core\RevenueWidget;
use SilverShop\Dashboard\Widget\Core\TopProductsWidget;
use SilverShop\Dashboard\Widget\DashboardWidget;
use SilverShop\Dashboard\Widget\DashboardWidgetRegistry;
use SilverStripe\Dev\SapphireTest;

class DashboardWidgetRegistryTest extends SapphireTest
{
    /**
     * available() logs a member in with a permission, which writes Group/Member records, so this
     * suite needs a test database.
     */
    protected $usesDatabase = true;

    /**
     * The seven baseline widgets are registered and instantiate to the right classes, keyed by their
     * identifier.
     */
    public function testAllReturnsBaselineWidgets(): void
    {
        $registry = DashboardWidgetRegistry::create();
        $all = $registry->all();

        $expected = [
            'revenue' => RevenueWidget::class,
            'orders' => OrdersWidget::class,
            'aov' => AverageOrderValueWidget::class,
            'pending-fulfilment' => PendingFulfilmentWidget::class,
            'order-status-funnel' => OrderStatusFunnelWidget::class,
            'top-products' => TopProductsWidget::class,
            'recent-orders' => RecentOrdersWidget::class,
            'orders-to-handle' => \SilverShop\Dashboard\Widget\Core\OrdersToHandleWidget::class,
        ];

        foreach ($expected as $identifier => $class) {
            $this->assertArrayHasKey($identifier, $all, "widget '{$identifier}' is registered");
            $this->assertInstanceOf($class, $all[$identifier], "widget '{$identifier}' is a {$class}");
            $this->assertInstanceOf(DashboardWidget::class, $all[$identifier]);
        }
    }

    public function testGetReturnsOneWidgetOrNull(): void
    {
        $registry = DashboardWidgetRegistry::create();

        $this->assertInstanceOf(RevenueWidget::class, $registry->get('revenue'));
        $this->assertNull($registry->get('does-not-exist'));
    }

    /**
     * available() filters by permission: an admin sees the whole baseline (core widgets are always
     * available), an anonymous visitor sees none.
     */
    public function testAvailableFiltersByPermission(): void
    {
        $registry = DashboardWidgetRegistry::create();

        $this->logInWithPermission('ADMIN');
        $this->assertCount(8, $registry->available(), 'an admin sees every baseline widget');

        $this->logOut();
        $this->assertCount(0, $registry->available(), 'an anonymous visitor sees no widgets');
    }
}
