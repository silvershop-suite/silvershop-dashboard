<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget;

use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Security\Member;

/**
 * Registry of dashboard widgets. Widgets are declared in config (identifier => Injector service) so a
 * feature module can plug its own widget in without code changes:
 *
 *   SilverShop\Dashboard\Widget\DashboardWidgetRegistry:
 *     widgets:
 *       low-stock: '%$SilverShop\Stock\Dashboard\LowStockWidget'
 *
 * This mirrors silvershop-suite/newsletter's NewsletterProviderRegistry and silvershop-suite/reviews'
 * ReviewProviderRegistry (Configurable + Injectable, a `private static array` config map, all()/get()).
 *
 * {@link self::all()} returns every registered widget (unfiltered), keyed by its identifier.
 * {@link self::available()} is the guarded accessor the dashboard actually renders from: it filters
 * all() down to the widgets that {@link DashboardWidget::isAvailable()} (installed) AND the member may
 * {@link DashboardWidget::canView()} (permission).
 */
class DashboardWidgetRegistry
{
    use Configurable;
    use Injectable;

    /**
     * @var array<string, string> identifier => Injector service name / class
     */
    private static array $widgets = [];

    /**
     * Every registered widget, instantiated and keyed by its getIdentifier(). Unfiltered — use
     * {@link self::available()} for the list to render.
     *
     * @return array<string, DashboardWidget>
     */
    public function all(): array
    {
        $widgets = [];
        foreach ((array) self::config()->get('widgets') as $service) {
            if (!$service) {
                continue;
            }
            /** @var DashboardWidget $widget */
            $widget = Injector::inst()->get($service);
            $widgets[$widget->getIdentifier()] = $widget;
        }

        return $widgets;
    }

    public function get(string $identifier): ?DashboardWidget
    {
        return $this->all()[$identifier] ?? null;
    }

    /**
     * The widgets the given member may see right now: available (installed) AND viewable (permission).
     * This is what the dashboard section iterates over.
     *
     * @return array<string, DashboardWidget>
     */
    public function available(?Member $member = null): array
    {
        return array_filter(
            $this->all(),
            static fn (DashboardWidget $widget): bool => $widget->isAvailable() && $widget->canView($member)
        );
    }
}
