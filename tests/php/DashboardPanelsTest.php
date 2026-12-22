<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Tests;

use SilverShop\Admin\OrdersAdmin;
use SilverShop\Dashboard\DashboardAdmin;
use SilverShop\Dashboard\Security\DashboardPermissionProvider;
use SilverShop\Dashboard\Widget\Gated\AbstractGatedKpiWidget;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;

/**
 * The panels come from DashboardAdmin.panels: sorted, a width of 1 to 12, `false` leaves one out, a project can add
 * its own. A module tile also needs access to the module's CMS section.
 */
class DashboardPanelsTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testPanelsAreSortedAndCanBeLeftOut(): void
    {
        Config::modify()->merge(DashboardAdmin::class, 'panels', [
            'revenue-over-time' => false,
            'workshop-orders' => ['width' => 20, 'sort' => 55],
            'recent-orders' => ['width' => 0, 'sort' => 5],
        ]);

        $list = DashboardAdmin::singleton()->panelList();

        $this->assertArrayNotHasKey('revenue-over-time', $list);
        $this->assertSame('recent-orders', array_key_first($list), 'sort 5 comes first');
        $this->assertSame(1, $list['recent-orders'], 'a width below 1 becomes 1');
        $this->assertSame(12, $list['workshop-orders'], 'a width above 12 becomes 12');
        $keys = array_keys($list);
        $this->assertSame(
            array_search('orders-to-handle', $keys, true) + 1,
            array_search('workshop-orders', $keys, true),
            'sort 55 lands between orders-to-handle (50) and the next panel'
        );
    }

    public function testListsComeBeforeTheChartsByDefault(): void
    {
        $keys = array_keys(DashboardAdmin::singleton()->panelList());

        $this->assertLessThan(array_search('revenue-over-time', $keys, true), array_search('orders-to-handle', $keys, true));
        $this->assertLessThan(array_search('revenue-over-time', $keys, true), array_search('recent-orders', $keys, true));
    }

    public function testATileAlsoNeedsAccessToItsModule(): void
    {
        $widget = new class extends AbstractGatedKpiWidget {
            public function getIdentifier(): string
            {
                return 'test-tile';
            }

            public function getTitle(): string
            {
                return 'Test';
            }

            public function getData(\SilverShop\Dashboard\DashboardContext $context): array
            {
                return [];
            }

            protected function backingClass(): string
            {
                return OrdersAdmin::class;
            }

            protected function sectionClass(): string
            {
                return OrdersAdmin::class;
            }
        };

        $this->logInWithPermission(DashboardPermissionProvider::ACCESS_DASHBOARD);
        $this->assertFalse($widget->canView(), 'the dashboard permission alone is not enough');

        $this->logInWithPermission([DashboardPermissionProvider::ACCESS_DASHBOARD, 'CMS_ACCESS_' . OrdersAdmin::class]);
        $this->assertTrue($widget->canView());
    }
}
