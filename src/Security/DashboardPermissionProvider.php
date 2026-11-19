<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Security;

use SilverStripe\Security\PermissionProvider;

/**
 * Declares the dedicated SHOP_ACCESS_Dashboard permission that gates the dashboard section and, by
 * default, every baseline widget. It is discovered automatically by the framework via the
 * {@link PermissionProvider} interface — no YAML registration is required.
 *
 * {@link \SilverShop\Dashboard\DashboardAdmin} sets this as its required_permission_codes, and each
 * baseline widget returns it from requiredPermission(), so a member who can open the dashboard sees the
 * baseline cards. Feature-module widgets may require a narrower permission (e.g. a reviews widget gating
 * on reviews-admin access); order/revenue widgets can later reuse silvershop-suite/order-admin's
 * SHOP_MANAGE_ORDERS when that module is present.
 */
class DashboardPermissionProvider implements PermissionProvider
{
    public const ACCESS_DASHBOARD = 'SHOP_ACCESS_Dashboard';

    /**
     * @return array<string, array<string, mixed>>
     */
    public function providePermissions(): array
    {
        return [
            self::ACCESS_DASHBOARD => [
                'name' => _t(
                    self::class . '.ACCESS_DASHBOARD',
                    'Access the shop dashboard'
                ),
                'category' => _t(self::class . '.CATEGORY', 'Shop'),
                'help' => _t(
                    self::class . '.ACCESS_DASHBOARD_HELP',
                    'Allow viewing the shop dashboard section and its KPI / chart widgets.'
                ),
                'sort' => 40,
            ],
        ];
    }
}
