<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Core;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Dashboard\Widget\AbstractWidget;

/**
 * Average order value in the selected window: paid revenue ÷ paid order count, with the delta vs the
 * previous period. Reuses the revenue + orders aggregates (no extra query shape).
 */
class AverageOrderValueWidget extends AbstractWidget
{
    public function getIdentifier(): string
    {
        return 'aov';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Average order value');
    }

    public function getColumns(): int
    {
        return 4;
    }

    public function getData(DashboardContext $context): array
    {
        $current = $this->averageFor($context->getStart(), $context->getEnd());
        $previous = $context->isCompare()
            ? $this->averageFor($context->getPreviousStart(), $context->getPreviousEnd())
            : 0.0;

        return [
            'value' => $current,
            'valueFormatted' => $this->money($current),
            'previous' => $previous,
            'deltaPct' => $context->isCompare() ? $this->deltaPct($current, $previous) : null,
            'series' => $this->averageSeries($context->getStart(), $context->getEnd()),
        ];
    }

    /**
     * Daily average order value (daily revenue ÷ daily paid orders) for the sparkline. Days with no
     * paid orders yield 0.0.
     *
     * @return array<int, array{date: string, value: float}>
     */
    private function averageSeries(string $start, string $end): array
    {
        $ordersByDate = [];
        foreach ($this->paidDailySeries($start, $end, 'orders') as $point) {
            $ordersByDate[$point['date']] = $point['value'];
        }

        $series = [];
        foreach ($this->paidDailySeries($start, $end, 'revenue') as $point) {
            $count = $ordersByDate[$point['date']] ?? 0.0;
            $series[] = [
                'date' => $point['date'],
                'value' => $count > 0 ? $point['value'] / $count : 0.0,
            ];
        }

        return $series;
    }

    /**
     * Revenue divided by order count for a window, with a divide-by-zero guard (no orders → 0.0).
     */
    private function averageFor(string $start, string $end): float
    {
        $count = $this->paidCount($start, $end);
        if ($count === 0) {
            return 0.0;
        }

        return $this->paidSum($start, $end) / $count;
    }
}
