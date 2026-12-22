<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Gated;

use SilverShop\AbandonedCart\Model\CartRecovery;
use SilverShop\Dashboard\DashboardContext;

/**
 * Carts recovered — recovered / tracked abandoned carts in the window, with the recovery rate. Gated on
 * silvershop-suite/abandoned-cart's {@link CartRecovery}.
 */
class CartsRecoveredWidget extends AbstractGatedKpiWidget
{
    public function getIdentifier(): string
    {
        return 'carts-recovered';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Carts recovered');
    }

    protected function backingClass(): string
    {
        return CartRecovery::class;
    }

    protected function sectionClass(): string
    {
        return 'SilverShop\\AbandonedCart\\Admin\\AbandonedCartAdmin';
    }

    public function getData(DashboardContext $context): array
    {
        if (!$this->isAvailable()) {
            return ['valueFormatted' => '0/0', 'caption' => ''];
        }

        $start = $context->getStart();
        $end = $context->getEnd();

        $total = CartRecovery::get()->filter([
            'Created:GreaterThanOrEqual' => $start,
            'Created:LessThanOrEqual' => $end,
        ])->count();

        $recovered = CartRecovery::get()->filter([
            'Status' => 'Recovered',
            'RecoveredAt:GreaterThanOrEqual' => $start,
            'RecoveredAt:LessThanOrEqual' => $end,
        ])->count();

        $pct = $total > 0 ? (int) round($recovered / $total * 100) : 0;

        return [
            'valueFormatted' => $recovered . '/' . $total,
            'caption' => sprintf(_t(self::class . '.CAPTION', '%d%% recovery · last 30 days'), $pct),
        ];
    }
}
