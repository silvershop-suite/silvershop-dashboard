<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\AbstractWidget;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\ORM\Queries\SQLSelect;

/**
 * Top products by revenue (and units sold) for the selected window, ranked and limited. Mirrors
 * silvershop-suite/reports' BestSellersByRevenueReport join exactly — the per-line total lives on
 * SilverShop_OrderAttribute.CalculatedTotal, the quantity on SilverShop_OrderItem, the product link on
 * SilverShop_Product_OrderItem.ProductID, and the title on SiteTree — filtered here to orders paid in
 * the window (rather than the report's placed-status filter) to match the other sales widgets.
 */
class TopProductsWidget extends AbstractWidget
{
    use Configurable;

    /**
     * How many products to list.
     */
    private static int $limit = 7;

    public function getIdentifier(): string
    {
        return 'top-products';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Top products');
    }

    public function getColumns(): int
    {
        return 6;
    }

    public function getData(DashboardContext $context): array
    {
        $limit = max(1, (int) $this->config()->get('limit'));

        $query = SQLSelect::create();
        $query->setSelect([
            'Product' => '"st"."Title"',
            'Units' => 'SUM("oi"."Quantity")',
            'Revenue' => 'SUM("oa"."CalculatedTotal")',
        ]);
        $query->setFrom('"SilverShop_OrderAttribute" AS "oa"');
        $query->addInnerJoin('SilverShop_OrderItem', '"oi"."ID" = "oa"."ID"', 'oi');
        $query->addInnerJoin('SilverShop_Product_OrderItem', '"poi"."ID" = "oa"."ID"', 'poi');
        $query->addInnerJoin('SilverShop_Order', '"o"."ID" = "oa"."OrderID"', 'o');
        $query->addInnerJoin('SiteTree', '"st"."ID" = "poi"."ProductID"', 'st');
        $query->addWhere('"o"."Paid" IS NOT NULL');
        $query->addWhere(['"o"."Paid" >= ?' => $context->getStart()]);
        $query->addWhere(['"o"."Paid" <= ?' => $context->getEnd()]);
        $query->setGroupBy(['"poi"."ProductID"', '"st"."Title"']);
        $query->setOrderBy('SUM("oa"."CalculatedTotal")', 'DESC');
        $query->setLimit($limit);

        $rows = [];
        foreach ($query->execute() as $row) {
            $rows[] = [
                'product' => (string) $row['Product'],
                'units' => (int) $row['Units'],
                'revenue' => (float) $row['Revenue'],
            ];
        }

        return [
            'rows' => $rows,
        ];
    }
}
