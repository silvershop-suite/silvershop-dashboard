<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Gated;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Stock\Model\ProductWarehouseStock;
use SilverStripe\Core\Config\Configurable;

/**
 * Low / out of stock — how many stocked (not-unlimited) warehouse items are at or below the low-stock
 * threshold. Gated on silvershop/stock's {@link ProductWarehouseStock}.
 */
class LowStockWidget extends AbstractGatedKpiWidget
{
    use Configurable;

    private static int $low_stock_threshold = 5;

    public function getIdentifier(): string
    {
        return 'low-stock';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Low / out of stock');
    }

    protected function backingClass(): string
    {
        return ProductWarehouseStock::class;
    }

    public function getData(DashboardContext $context): array
    {
        if (!$this->isAvailable()) {
            return ['valueFormatted' => '0', 'caption' => ''];
        }

        $threshold = max(0, (int) $this->config()->get('low_stock_threshold'));

        // One count in the database (Quantity is a text column): before, every stock row was loaded into PHP.
        $count = ProductWarehouseStock::get()
            ->filter('Unlimited', 0)
            ->exclude('Quantity', ['', null])
            ->where(['("Quantity" + 0) <= ?' => $threshold])
            ->count();

        return [
            'valueFormatted' => (string) $count,
            'caption' => _t(self::class . '.CAPTION', 'items at/below threshold'),
        ];
    }
}
