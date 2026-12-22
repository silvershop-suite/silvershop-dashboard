<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Tests\Widget;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\Core\OrderListWidget;
use SilverShop\Dashboard\Widget\Core\OrdersToHandleWidget;
use SilverShop\Model\Order;
use SilverShop\Model\Product\OrderItem;
use SilverShop\Page\Product;
use SilverShop\Page\ProductCategory;
use SilverStripe\Dev\SapphireTest;

class OrderListWidgetTest extends SapphireTest
{
    protected $usesDatabase = true;

    private function context(): DashboardContext
    {
        return DashboardContext::create(date('Y-m-d') . ' 00:00:00', date('Y-m-d') . ' 23:59:59', DashboardContext::RANGE_TODAY, false);
    }

    private function order(string $status, string $placed, ?Product $product = null): Order
    {
        $order = Order::create();
        $order->Status = $status;
        $order->Placed = $placed;
        $order->write();
        if ($product) {
            $item = OrderItem::create();
            $item->OrderID = $order->ID;
            $item->ProductID = $product->ID;
            $item->Quantity = 1;
            $item->write();
        }

        return $order;
    }

    public function testOrdersToHandleArePaidOrProcessingOldestFirst(): void
    {
        $newer = $this->order('Paid', '2026-12-20 10:00:00');
        $older = $this->order('Processing', '2026-12-18 10:00:00');
        $this->order('Sent', '2026-12-19 10:00:00');
        $this->order('Cart', '2026-12-19 10:00:00');

        $ids = OrdersToHandleWidget::create()->orders($this->context())->column('ID');

        $this->assertSame([$older->ID, $newer->ID], $ids);
    }

    public function testOnlyOrdersWithAProductInTheCategories(): void
    {
        $workshops = ProductCategory::create(['Title' => 'Workshops', 'URLSegment' => 'workshops']);
        $workshops->write();
        $chocolate = ProductCategory::create(['Title' => 'Chocolate', 'URLSegment' => 'chocolate']);
        $chocolate->write();
        $workshop = Product::create(['Title' => 'Bonbon workshop', 'ParentID' => $workshops->ID]);
        $workshop->write();
        $bar = Product::create(['Title' => 'Bar', 'ParentID' => $chocolate->ID]);
        $bar->write();

        $booked = $this->order('Paid', '2026-12-20 10:00:00', $workshop);
        $this->order('Paid', '2026-12-21 10:00:00', $bar);

        $widget = OrderListWidget::create()->setCategories(['workshops'])->setTitle('Workshops');

        $this->assertSame([$booked->ID], $widget->orders($this->context())->column('ID'));
        $this->assertSame('Workshops', $widget->getTitle());
        $this->assertSame([], OrderListWidget::create()->setCategories(['nothing-here'])->orders($this->context())->column('ID'));
    }
}
