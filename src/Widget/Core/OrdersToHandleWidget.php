<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

/**
 * The orders that still need doing: paid or being processed, the oldest first.
 */
class OrdersToHandleWidget extends OrderListWidget
{
    protected string $identifier = 'orders-to-handle';

    /**
     * @var array<int, string>
     */
    protected array $statuses = ['Paid', 'Processing'];

    protected string $sort = self::SORT_OLDEST;

    public function getTitle(): string
    {
        return $this->title !== '' ? $this->title : _t(self::class . '.TITLE', 'Orders to handle');
    }

    public function getEmptyText(): string
    {
        return _t(self::class . '.EMPTY', 'Nothing to handle.');
    }
}
