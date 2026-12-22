<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

use SilverStripe\Core\Config\Configurable;

/**
 * The newest placed orders, every status.
 */
class RecentOrdersWidget extends OrderListWidget
{
    use Configurable;

    /**
     * How many orders to show.
     */
    private static int $limit = 8;

    protected string $identifier = 'recent-orders';

    public function __construct()
    {
        $this->setLimit((int) static::config()->get('limit'));
    }

    public function getTitle(): string
    {
        return $this->title !== '' ? $this->title : _t(self::class . '.TITLE', 'Recent orders');
    }

    public function getEmptyText(): string
    {
        return _t(self::class . '.EMPTY', 'No orders yet.');
    }
}
