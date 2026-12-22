<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Gated;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Reviews\Model\Review;

/**
 * Reviews to moderate — how many product reviews are awaiting approval. Gated on silvershop-suite/reviews'
 * {@link Review} (which carries an Approved boolean).
 */
class ReviewsToModerateWidget extends AbstractGatedKpiWidget
{
    public function getIdentifier(): string
    {
        return 'reviews-to-moderate';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Reviews to moderate');
    }

    protected function backingClass(): string
    {
        return Review::class;
    }

    protected function sectionClass(): string
    {
        return 'SilverShop\\Reviews\\Admin\\ReviewsAdmin';
    }

    public function getData(DashboardContext $context): array
    {
        if (!$this->isAvailable()) {
            return ['valueFormatted' => '0', 'caption' => ''];
        }

        $count = Review::get()->filter('Approved', false)->count();

        return [
            'valueFormatted' => (string) $count,
            'caption' => _t(self::class . '.CAPTION', 'pending approval'),
        ];
    }
}
