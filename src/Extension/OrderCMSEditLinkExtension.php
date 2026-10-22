<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Extension;

use SilverShop\Admin\OrdersAdmin;
use SilverShop\Model\Order;
use SilverStripe\Admin\AdminRootController;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Extension;

/**
 * Give {@link Order} a real CMS edit link. SS6's {@link \SilverStripe\ORM\DataObject::getCMSEditLink()}
 * returns null unless something implements `updateCMSEditLink`, and core Order doesn't — so
 * `$order->CMSEditLink()` is empty everywhere (the dashboard's recent-orders list, deep-links, etc.).
 * This points it at the order's own screen in {@link OrdersAdmin}, built from that admin's url_segment and
 * the standard ModelAdmin GridField item-edit route, so links survive a url_segment change.
 *
 * Applied via the dashboard's _config, but it's generic (no dashboard dependency) and could live in core
 * / order-admin instead.
 */
class OrderCMSEditLinkExtension extends Extension
{
    public function updateCMSEditLink(&$link): void
    {
        /** @var Order $order */
        $order = $this->getOwner();
        if (!$order->ID || !class_exists(OrdersAdmin::class)) {
            return;
        }

        $segment = (string) Config::inst()->get(OrdersAdmin::class, 'url_segment') ?: 'orders';
        $sanitised = str_replace('\\', '-', Order::class);

        $link = Controller::join_links(
            AdminRootController::admin_url(),
            $segment,
            $sanitised,
            'EditForm',
            'field',
            $sanitised,
            'item',
            (int) $order->ID,
            'edit'
        );
    }
}
