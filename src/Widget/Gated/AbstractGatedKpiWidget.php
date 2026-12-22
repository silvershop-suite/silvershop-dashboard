<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget\Gated;

use SilverShop\Dashboard\Widget\AbstractWidget;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;

/**
 * Base for the module-gated KPI tiles on the dashboard's bottom row (low stock, reviews to moderate,
 * carts recovered, newsletter signups). Each tile only lights up when its backing module is installed —
 * {@link self::isAvailable()} is a {@link class_exists()} check on {@link self::backingClass()} — so the
 * dashboard stays inert for shops that don't run that feature.
 *
 * Subclasses just name their backing class and compute getData(); rendering is the shared KPI card.
 */
abstract class AbstractGatedKpiWidget extends AbstractWidget
{
    public function getColumns(): int
    {
        return 3;
    }

    /**
     * Fully-qualified class name whose presence means the backing module is installed.
     */
    abstract protected function backingClass(): string;

    public function isAvailable(): bool
    {
        return class_exists($this->backingClass());
    }

    /**
     * The CMS section of the module behind the tile, or null. A member also needs access to that section: a tile
     * only shows what its viewer may see there (the dashboard permission alone isn't enough).
     */
    protected function sectionClass(): ?string
    {
        return null;
    }

    public function canView(?Member $member = null): bool
    {
        if (!parent::canView($member)) {
            return false;
        }
        $section = $this->sectionClass();
        if ($section === null || !class_exists($section)) {
            return true;
        }

        return Permission::checkMember($member ?: Security::getCurrentUser(), 'CMS_ACCESS_' . $section);
    }
}
