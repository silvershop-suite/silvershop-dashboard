<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Tests\Widget;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\Core\AverageOrderValueWidget;
use SilverShop\Dashboard\Widget\Core\OrderStatusFunnelWidget;
use SilverShop\Dashboard\Widget\Core\OrdersWidget;
use SilverShop\Dashboard\Widget\Core\PendingFulfilmentWidget;
use SilverShop\Dashboard\Widget\Core\RecentOrdersWidget;
use SilverShop\Dashboard\Widget\Core\RevenueWidget;
use SilverShop\Dashboard\Widget\Core\TopProductsWidget;
use SilverShop\Dashboard\Widget\DashboardWidget;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;

class CoreWidgetsTest extends SapphireTest
{
    protected $usesDatabase = true;

    /**
     * @return array<int, class-string<DashboardWidget>>
     */
    private function widgetClasses(): array
    {
        return [
            RevenueWidget::class,
            OrdersWidget::class,
            AverageOrderValueWidget::class,
            PendingFulfilmentWidget::class,
            OrderStatusFunnelWidget::class,
            TopProductsWidget::class,
            RecentOrdersWidget::class,
        ];
    }

    private function context(): DashboardContext
    {
        $start = date('Y-m-d', strtotime('-29 days')) . ' 00:00:00';
        $end = date('Y-m-d') . ' 23:59:59';

        return DashboardContext::create($start, $end, DashboardContext::RANGE_30, true);
    }

    /**
     * Every baseline widget's getData() executes cleanly against an empty database — this exercises the
     * hand-written SQLSelect aggregates (and the ORM list) against the test database, as ReportsTest does
     * for the reports module.
     */
    public function testGetDataRunsCleanlyWithNoData(): void
    {
        $context = $this->context();

        foreach ($this->widgetClasses() as $class) {
            /** @var DashboardWidget $widget */
            $widget = Injector::inst()->create($class);
            $data = $widget->getData($context);
            $this->assertNotEmpty($data, "{$class}::getData() returns a populated array");
        }
    }

    /**
     * The compare-to-previous delta guards against divide-by-zero: with no previous data the delta is
     * null (rendered as "new") rather than a fatal or an infinite percentage.
     */
    public function testDeltaGuardOnEmptyData(): void
    {
        $data = RevenueWidget::create()->getData($this->context());

        $this->assertSame(0.0, $data['value'], 'no paid orders means zero revenue');
        $this->assertNull($data['deltaPct'], 'no previous base yields a null delta, not a divide-by-zero');
        $this->assertIsArray($data['series']);
    }

    /**
     * Core baseline widgets are always available (they depend only on silvershop/core).
     */
    public function testBaselineWidgetsAreAvailable(): void
    {
        foreach ($this->widgetClasses() as $class) {
            /** @var DashboardWidget $widget */
            $widget = Injector::inst()->create($class);
            $this->assertTrue($widget->isAvailable(), "{$class} is available with core only");
        }
    }
}
