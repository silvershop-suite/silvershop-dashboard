<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\AbstractWidget;
use SilverShop\Dashboard\Widget\DashboardOrderListWidget;
use SilverShop\Model\Order;
use SilverShop\Model\Product\OrderItem as ProductOrderItem;
use SilverShop\Page\Product;
use SilverShop\Page\ProductCategory;
use SilverStripe\ORM\DataList;

/**
 * A list of orders, set up in YAML: which statuses, which product categories, newest or oldest first, how many. A
 * shop adds one through the Injector and lists it in DashboardAdmin.panels, for example the orders for a workshop:
 *
 *   SilverStripe\Core\Injector\Injector:
 *     App\Dashboard\WorkshopOrders:
 *       class: SilverShop\Dashboard\Widget\Core\OrderListWidget
 *       properties:
 *         Identifier: workshop-orders
 *         Title: 'Workshops'
 *         Categories: [workshops]      # URL segments or IDs of product categories
 *         Statuses: [Paid, Processing]
 *   SilverShop\Dashboard\Widget\DashboardWidgetRegistry:
 *     widgets:
 *       workshop-orders: '%$App\Dashboard\WorkshopOrders'
 *   SilverShop\Dashboard\DashboardAdmin:
 *     panels:
 *       workshop-orders: { width: 6, sort: 55 }
 */
class OrderListWidget extends AbstractWidget implements DashboardOrderListWidget
{
    public const SORT_NEWEST = 'newest';

    public const SORT_OLDEST = 'oldest';

    protected string $identifier = 'order-list';

    protected string $title = '';

    /**
     * @var array<int, string>
     */
    protected array $statuses = [];

    /**
     * @var array<int, int|string>
     */
    protected array $categories = [];

    protected string $sort = self::SORT_NEWEST;

    protected int $maxRows = 8;

    public function setIdentifier(string $identifier): static
    {
        $this->identifier = $identifier;
        return $this;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    /**
     * @param array<int, string> $statuses Order statuses to show; empty = every placed order.
     */
    public function setStatuses(array $statuses): static
    {
        $this->statuses = array_values(array_filter(array_map('strval', $statuses)));
        return $this;
    }

    /**
     * @param array<int, int|string> $categories URL segments or IDs of product categories: only orders with a product
     *                                           in one of them (as its parent or one of its extra categories).
     */
    public function setCategories(array $categories): static
    {
        $this->categories = array_values($categories);
        return $this;
    }

    public function setSort(string $sort): static
    {
        $this->sort = $sort === self::SORT_OLDEST ? self::SORT_OLDEST : self::SORT_NEWEST;
        return $this;
    }

    public function setLimit(int $limit): static
    {
        $this->maxRows = max(1, $limit);
        return $this;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getTitle(): string
    {
        return $this->title !== '' ? $this->title : _t(self::class . '.TITLE', 'Orders');
    }

    public function getColumns(): int
    {
        return 6;
    }

    public function getEmptyText(): string
    {
        return _t(self::class . '.EMPTY', 'No orders.');
    }

    /**
     * @return DataList<Order>
     */
    public function orders(DashboardContext $context): DataList
    {
        $orders = Order::get();
        $hidden = array_values((array) Order::config()->get('hidden_status'));
        if ($hidden !== []) {
            $orders = $orders->exclude('Status', $hidden);
        }
        if ($this->statuses !== []) {
            $orders = $orders->filter('Status', $this->statuses);
        }
        if ($this->categories !== []) {
            $ids = $this->orderIdsInCategories();
            $orders = $orders->filter('ID', $ids !== [] ? $ids : [0]);
        }

        /** @var DataList<Order> $sorted */
        $sorted = $orders
            ->sort(['Placed' => $this->sort === self::SORT_OLDEST ? 'ASC' : 'DESC', 'ID' => 'DESC'])
            ->limit($this->maxRows);

        return $sorted;
    }

    public function getData(DashboardContext $context): array
    {
        $rows = [];
        foreach ($this->orders($context) as $order) {
            /** @var Order $order */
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

        return ['rows' => $rows];
    }

    /**
     * @return array<int, int>
     */
    private function orderIdsInCategories(): array
    {
        $ids = array_filter($this->categories, 'is_numeric');
        $segments = array_diff($this->categories, $ids);
        $categories = ProductCategory::get();
        $categoryIds = array_merge(
            $ids === [] ? [] : $categories->filter('ID', array_map('intval', $ids))->column('ID'),
            $segments === [] ? [] : $categories->filter('URLSegment', array_values($segments))->column('ID')
        );
        if ($categoryIds === []) {
            return [];
        }
        /** @var DataList<Product> $products */
        $products = Product::get();
        $productIds = array_unique(array_merge(
            $products->filter('ParentID', $categoryIds)->column('ID'),
            $products->filter('ProductCategories.ID', $categoryIds)->column('ID')
        ));
        if ($productIds === []) {
            return [];
        }

        return array_map('intval', array_unique(ProductOrderItem::get()->filter('ProductID', $productIds)->column('OrderID')));
    }
}
