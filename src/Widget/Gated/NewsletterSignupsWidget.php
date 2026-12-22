<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Gated;

use SilverShop\Dashboard\DashboardContext;
use SilverShop\Newsletter\Model\NewsletterSubscription;

/**
 * Newsletter signups — confirmed subscriptions in the window, with the compare-to-previous delta. Gated
 * on silvershop-suite/newsletter's {@link NewsletterSubscription}.
 */
class NewsletterSignupsWidget extends AbstractGatedKpiWidget
{
    public function getIdentifier(): string
    {
        return 'newsletter-signups';
    }

    public function getTitle(): string
    {
        return _t(self::class . '.TITLE', 'Newsletter signups');
    }

    protected function backingClass(): string
    {
        return NewsletterSubscription::class;
    }

    protected function sectionClass(): string
    {
        return 'SilverShop\\Newsletter\\Admin\\NewsletterAdmin';
    }

    public function getData(DashboardContext $context): array
    {
        if (!$this->isAvailable()) {
            return ['valueFormatted' => '+0', 'caption' => '', 'deltaPct' => null];
        }

        $current = $this->signups($context->getStart(), $context->getEnd());
        $previous = $context->isCompare()
            ? $this->signups($context->getPreviousStart(), $context->getPreviousEnd())
            : 0;

        return [
            'valueFormatted' => '+' . $current,
            'caption' => _t(self::class . '.CAPTION', 'last 30 days'),
            'deltaPct' => $context->isCompare() ? $this->deltaPct((float) $current, (float) $previous) : null,
        ];
    }

    private function signups(string $start, string $end): int
    {
        return NewsletterSubscription::get()->filter([
            'Status' => 'Subscribed',
            'ConfirmedAt:GreaterThanOrEqual' => $start,
            'ConfirmedAt:LessThanOrEqual' => $end,
        ])->count();
    }
}
