<?php

declare(strict_types=1);

namespace SilverShop\Dashboard;

use SilverShop\CmsUi\Forms\GridLayoutField;
use SilverShop\CmsUi\Forms\PanelField;
use SilverShop\Dashboard\Forms\DashboardChartField;
use SilverShop\Dashboard\Forms\DashboardKpiField;
use SilverShop\Dashboard\Forms\DashboardListField;
use SilverShop\Dashboard\Security\DashboardPermissionProvider;
use SilverShop\Dashboard\Widget\DashboardWidget;
use SilverShop\Dashboard\Widget\DashboardWidgetRegistry;
use SilverShop\Model\Order;
use SilverStripe\Admin\AdminRootController;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Security;
use SilverStripe\View\Requirements;

/**
 * The shop dashboard CMS section — the suite's first {@link LeftAndMain} (every other admin is a
 * ModelAdmin). It is an at-a-glance overview, not a record editor: instead of an edit form it renders a
 * custom content template (DashboardAdmin_Content.ss) holding a date-range + compare control and a
 * responsive grid of widget cards.
 *
 * Rendering approach (SS6): LeftAndMain's content region is produced by
 * getTemplatesWithSuffix('_Content') — both the full-page render (LeftAndMain.ss → $Content) and the
 * in-app PJAX "Content" fragment resolve to it. Providing DashboardAdmin_Content.ss therefore replaces
 * the content with our own markup for both paths, with no form-schema involvement. The charts are
 * mounted by client/js/dashboard.js (loaded as a normal admin requirement) over per-widget JSON embedded
 * in inert <script type="application/json"> blocks, so no live AJAX endpoint is needed for v1.
 */
class DashboardAdmin extends LeftAndMain
{
    private static string $url_segment = 'shop-dashboard';

    private static string $menu_title = 'Dashboard';

    private static string $menu_icon_class = 'ss-icon-layout-dashboard';

    /**
     * Sort near the top of the CMS menu.
     */
    private static int $menu_priority = 200;

    /**
     * Gate the whole section on the dedicated dashboard permission (ADMIN and "access all CMS sections"
     * bypass as usual). Baseline widgets default to the same code, so a member who can open the section
     * sees the baseline cards.
     */
    private static string|array $required_permission_codes = DashboardPermissionProvider::ACCESS_DASHBOARD;

    private ?DashboardContext $dashboardContext = null;

    protected function init(): void
    {
        parent::init();

        // cms-ui's stylesheet is injected CMS-wide by that module; here we add Chart.js (vendored, so the
        // admin works offline / under strict CSP), the chart mount script, and this section's thin skin.
        Requirements::javascript('silvershop-suite/dashboard: client/thirdparty/chart.umd.min.js');
        Requirements::javascript('silvershop-suite/dashboard: client/js/dashboard.js');
        Requirements::css('silvershop-suite/dashboard: client/css/dashboard.css');
    }

    /**
     * The dashboard edit form. Rather than a record editor, this lays real CMS fields out with the
     * suite's cms-ui primitives: a {@link GridLayoutField} of {@link PanelField} cards in a fixed layout
     * that mirrors the dashboard design (a configurable DataObject layout — rows → panels — is a later
     * phase, see DECISIONS):
     *
     *   row 1 — 4 KPI tiles (3 cols each): Revenue, Orders, Avg. order value, Pending fulfilment
     *   row 2 — Revenue over time (full-width hero chart)
     *   row 3 — Order status funnel + Top products (6 + 6)
     *   row 4 — Recent orders (full-width)
     *
     * Rebuild approach: lay out every panel first (this skeleton step), then fill each panel body with
     * its real field / component one step at a time — no flat HTML. "Recent orders" is already filled
     * (step 1) with a genuine, clickable {@link GridField}; the rest are empty placeholders for now.
     */
    public function getEditForm($id = null, $fields = null): Form
    {
        // name => [title, column span (of 12)]. Order = top-to-bottom; rows auto-flow when spans reach 12.
        $spec = [
            'ssd_revenue' => [_t(self::class . '.KPI_REVENUE', 'Revenue'), 3],
            'ssd_orders' => [_t(self::class . '.KPI_ORDERS', 'Orders'), 3],
            'ssd_aov' => [_t(self::class . '.KPI_AOV', 'Average order value'), 3],
            'ssd_pending' => [_t(self::class . '.KPI_PENDING', 'Pending fulfilment'), 3],
            'ssd_revenue_over_time' => [_t(self::class . '.REVENUE_OVER_TIME', 'Revenue over time'), 12],
            'ssd_recent_orders' => [_t(self::class . '.RECENT_ORDERS', 'Recent orders'), 6],
            'ssd_funnel' => [_t(self::class . '.ORDER_STATUS_FUNNEL', 'Order status funnel'), 6],
            'ssd_top_products' => [_t(self::class . '.TOP_PRODUCTS', 'Top products'), 6],
            'ssd_orders_over_time' => [_t(self::class . '.ORDERS_OVER_TIME', 'Orders over time'), 6],
        ];

        $panels = [];
        $columns = [];
        foreach ($spec as $name => [$title, $span]) {
            $panel = PanelField::create($name, $title);

            $body = $this->panelBody($name, $title);
            if ($body instanceof DashboardKpiField) {
                // The KPI tile renders its own label inside (per the design) — hide the panel head bar.
                $panel->addExtraClass('ssd-panel--kpi');
                $panel->push($body);
            } elseif ($body instanceof FormField) {
                $panel->push($body);
                if ($name === 'ssd_recent_orders') {
                    $panel->setActions(
                        '<a href="' . AdminRootController::admin_url('orders')
                        . '" class="ssd-panel__action">'
                        . _t(self::class . '.ALL_ORDERS', 'All orders →') . '</a>'
                    );
                }
            } else {
                // Not filled yet: laid out empty now, filled with its real component in a later step.
                $panel->addExtraClass('ssd-panel--placeholder');
            }

            $panels[] = $panel;
            $columns[$name] = ['xs' => $span];
        }

        // Bottom row: module-gated KPI tiles — only those whose backing module is installed and that the
        // member may view (each is a registered DashboardWidget; absent modules simply don't appear).
        $member = Security::getCurrentUser();
        $registry = Injector::inst()->get(DashboardWidgetRegistry::class);
        foreach (['low-stock', 'reviews-to-moderate', 'carts-recovered', 'newsletter-signups'] as $identifier) {
            $widget = $registry->get($identifier);
            if (!$widget instanceof DashboardWidget || !$widget->canView($member)) {
                continue;
            }

            $name = 'ssd_' . str_replace('-', '_', $identifier);
            $panel = PanelField::create($name, $widget->getTitle())->addExtraClass('ssd-panel--kpi');
            $panel->push($this->gatedKpiField($widget));

            $panels[] = $panel;
            $columns[$name] = ['xs' => 3];
        }

        // Extension point: add / remove / reorder dashboard panels before the grid is built. Each entry
        // in $panels is a cms-ui PanelField; $columns maps its field name => ['xs' => <span of 12>].
        $this->extend('updateDashboardPanels', $panels, $columns);

        $layout = GridLayoutField::create('DashboardMain', $panels)
            ->enableFullWidth()
            ->setSeparator(false)
            ->setEqualHeight()
            ->addExtraClass('ssd-dashboard')
            ->setColumns($columns);

        $form = Form::create(
            $this,
            'EditForm',
            FieldList::create($layout),
            FieldList::create()
        )->setHTMLID('Form_EditForm');

        $form->addExtraClass('cms-edit-form cms-panel-padded center flexbox-area-grow');
        $form->setTemplate($this->getTemplatesWithSuffix('_EditForm'));
        $form->setFormAction(Controller::join_links($this->Link(), 'EditForm'));
        $form->setAttribute('data-pjax-fragment', 'CurrentForm');

        $this->extend('updateEditForm', $form);

        return $form;
    }

    /**
     * The real component for a panel body, or null when the panel is still an empty placeholder (filled
     * in a later step). Captions are the view-side descriptors for each KPI (the widgets own the data).
     */
    private function panelBody(string $name, string $label = ''): ?FormField
    {
        return match ($name) {
            'ssd_revenue' => $this->kpiField('revenue', $label, _t(self::class . '.CAP_REVENUE', 'Paid-order revenue')),
            'ssd_orders' => $this->kpiField(
                'orders',
                $label,
                _t(self::class . '.CAP_ORDERS', 'Paid orders, excl. carts & cancelled')
            ),
            'ssd_aov' => $this->kpiField('aov', $label, _t(self::class . '.CAP_AOV', 'Revenue ÷ paid orders')),
            'ssd_pending' => $this->kpiField(
                'pending-fulfilment',
                $label,
                _t(self::class . '.CAP_PENDING', 'awaiting dispatch →')
            )->setNotePill(_t(self::class . '.NOTE_PENDING', 'Paid + Processing'), 'neutral'),
            'ssd_revenue_over_time' => $this->revenueChartField(),
            'ssd_funnel' => $this->funnelChartField(),
            'ssd_orders_over_time' => $this->ordersOverTimeChartField(),
            'ssd_top_products' => $this->topProductsChartField(),
            'ssd_recent_orders' => $this->recentOrdersListField(),
            default => null,
        };
    }

    /**
     * Revenue over time — a filled line chart of daily paid revenue for the window.
     */
    private function revenueChartField(): DashboardChartField
    {
        $series = $this->widgetData('revenue')['series'] ?? [];

        $labels = [];
        $values = [];
        $fallback = [];
        foreach ((array) $series as $point) {
            $date = (string) ($point['date'] ?? '');
            $value = (float) ($point['value'] ?? 0);
            $labels[] = $date;
            $values[] = $value;
            $fallback[] = ['label' => $date, 'value' => number_format($value, 2)];
        }

        return DashboardChartField::create('chart_revenue')
            ->setChartType('line')
            ->setLabels($labels)
            ->setValues($values)
            ->setFallbackRows($fallback);
    }

    /**
     * Orders over time — a vertical bar per day of paid-order count for the window.
     */
    private function ordersOverTimeChartField(): DashboardChartField
    {
        $series = $this->widgetData('orders')['series'] ?? [];

        $labels = [];
        $values = [];
        $variants = [];
        $fallback = [];
        foreach ((array) $series as $point) {
            $date = (string) ($point['date'] ?? '');
            $count = (int) ($point['value'] ?? 0);
            $labels[] = $date;
            $values[] = $count;
            $variants[] = 'info';
            $fallback[] = ['label' => $date, 'value' => $count];
        }

        return DashboardChartField::create('chart_orders_over_time')
            ->setChartType('bar')
            ->setLabels($labels)
            ->setValues($values)
            ->setVariants($variants)
            ->setFallbackRows($fallback);
    }

    /**
     * Order status funnel — a horizontal bar per status, coloured by the status' semantic variant.
     */
    private function funnelChartField(): DashboardChartField
    {
        $rows = $this->widgetData('order-status-funnel')['rows'] ?? [];

        $labels = [];
        $values = [];
        $variants = [];
        $fallback = [];
        foreach ((array) $rows as $row) {
            $label = (string) ($row['label'] ?? '');
            $count = (int) ($row['count'] ?? 0);
            $labels[] = $label;
            $values[] = $count;
            $variants[] = $this->statusVariant((string) ($row['status'] ?? ''));
            $fallback[] = ['label' => $label, 'value' => $count];
        }

        return DashboardChartField::create('chart_funnel')
            ->setChartType('bar')
            ->setOrientation('horizontal')
            ->setLabels($labels)
            ->setValues($values)
            ->setVariants($variants)
            ->setFallbackRows($fallback);
    }

    /**
     * Top products — a horizontal bar per product, ranked by paid revenue.
     */
    private function topProductsChartField(): DashboardChartField
    {
        $rows = $this->widgetData('top-products')['rows'] ?? [];

        $labels = [];
        $values = [];
        $variants = [];
        $fallback = [];
        foreach ((array) $rows as $row) {
            $product = (string) ($row['product'] ?? '');
            $revenue = (float) ($row['revenue'] ?? 0);
            $labels[] = $product;
            $values[] = $revenue;
            $variants[] = 'info';
            $fallback[] = ['label' => $product, 'value' => number_format($revenue, 2)];
        }

        return DashboardChartField::create('chart_top_products')
            ->setChartType('bar')
            ->setOrientation('horizontal')
            ->setLabels($labels)
            ->setValues($values)
            ->setVariants($variants)
            ->setFallbackRows($fallback);
    }

    /**
     * A backing widget's computed payload for the current window (empty array when the widget is absent).
     *
     * @return array<string, mixed>
     */
    private function widgetData(string $identifier): array
    {
        $widget = Injector::inst()->get(DashboardWidgetRegistry::class)->get($identifier);

        return $widget instanceof DashboardWidget ? $widget->getData($this->getDashboardContext()) : [];
    }

    /**
     * cms-ui badge variant for an order status (mirrors the widgets' own status colouring).
     */
    private function statusVariant(string $status): string
    {
        return match ($status) {
            'Sent', 'Complete' => 'success',
            'Paid' => 'warning',      // orange — stands out as awaiting fulfilment
            'Processing' => 'info',
            'Unpaid' => 'danger',     // red — frees orange for Paid
            default => 'neutral',     // Cart + cancelled states → grey
        };
    }

    /**
     * A KPI tile backed by a real widget: reads the widget's {@link DashboardWidget::getData()} for the
     * current window and maps it onto a {@link DashboardKpiField} (label + formatted value +
     * compare-to-previous delta pill + caption). The daily series is stored on the field for its sparkline.
     */
    private function kpiField(string $widgetIdentifier, string $label, string $caption = ''): DashboardKpiField
    {
        /** @var DashboardWidgetRegistry $registry */
        $registry = Injector::inst()->get(DashboardWidgetRegistry::class);
        $widget = $registry->get($widgetIdentifier);

        $field = DashboardKpiField::create('kpi_' . str_replace('-', '_', $widgetIdentifier));
        $field->setLabel($label)->setSubLabel($caption);

        if ($widget instanceof DashboardWidget) {
            $data = $widget->getData($this->getDashboardContext());

            $series = array_map(
                static fn ($point): float => is_array($point) ? (float) ($point['value'] ?? 0) : (float) $point,
                (array) ($data['series'] ?? [])
            );

            $field->setMetricValue((string) ($data['valueFormatted'] ?? ''))
                ->setDeltaPct(isset($data['deltaPct']) ? (float) $data['deltaPct'] : null)
                ->setTrendSeries($series);
        }

        return $field;
    }

    /**
     * A bottom-row gated KPI tile from its widget's payload (value + optional delta + caption). Reuses
     * the {@link DashboardKpiField} component; the widgets expose display-ready keys in getData().
     */
    private function gatedKpiField(DashboardWidget $widget): DashboardKpiField
    {
        $data = $widget->getData($this->getDashboardContext());

        $field = DashboardKpiField::create('gkpi_' . str_replace('-', '_', $widget->getIdentifier()));
        $field->setLabel($widget->getTitle())
            ->setMetricValue((string) ($data['valueFormatted'] ?? ''))
            ->setSubLabel((string) ($data['caption'] ?? ''))
            ->setDeltaPct(isset($data['deltaPct']) ? (float) $data['deltaPct'] : null);

        if (!empty($data['note'])) {
            $field->setNotePill((string) $data['note'], (string) ($data['noteKind'] ?? 'neutral'));
        }

        return $field;
    }

    /**
     * Recent orders as a compact {@link DashboardListField}: a tight, clickable table (no GridField
     * chrome) with a status badge and a right-aligned total. Carts excluded; newest first (Order's
     * default sort); each row links to the order via its CMSEditLink (see OrderCMSEditLinkExtension).
     */
    private function recentOrdersListField(): DashboardListField
    {
        return DashboardListField::create('RecentOrdersList')
            ->setList(Order::get()->exclude('Status', 'Cart'))
            ->setLimit(8)
            ->setColumns([
                'Reference' => _t(self::class . '.COL_REFERENCE', 'Order'),
                'Name' => _t(self::class . '.COL_CUSTOMER', 'Customer'),
                'StatusI18N' => [
                    'title' => _t(self::class . '.COL_STATUS', 'Status'),
                    'badge' => true,
                    'badgeVariant' => fn ($order): string => $this->statusVariant((string) $order->Status),
                ],
                'Total' => [
                    'title' => _t(self::class . '.COL_TOTAL', 'Total'),
                    'align' => 'right',
                    'format' => 'currency',
                ],
            ])
            ->setEmptyText(_t(self::class . '.NO_ORDERS', 'No orders yet.'));
    }

    /**
     * The window every widget renders for, derived once from the request (?range / ?from / ?to /
     * ?compare).
     */
    public function getDashboardContext(): DashboardContext
    {
        if (!$this->dashboardContext instanceof DashboardContext) {
            $this->dashboardContext = DashboardContext::fromRequest($this->getRequest());
        }

        return $this->dashboardContext;
    }

    /**
     * The date-range options for the control, with the active one marked selected.
     */
    public function RangeOptions(): ArrayList
    {
        $current = $this->getDashboardContext()->getRange();
        $options = [
            DashboardContext::RANGE_TODAY => _t(self::class . '.RANGE_TODAY', 'Today'),
            DashboardContext::RANGE_7 => _t(self::class . '.RANGE_7', 'Last 7 days'),
            DashboardContext::RANGE_30 => _t(self::class . '.RANGE_30', 'Last 30 days'),
            DashboardContext::RANGE_CUSTOM => _t(self::class . '.RANGE_CUSTOM', 'Custom'),
        ];

        $list = ArrayList::create();
        foreach ($options as $value => $label) {
            $list->push(ArrayData::create([
                'Value' => $value,
                'Label' => $label,
                'Selected' => $value === $current,
            ]));
        }

        return $list;
    }

    public function CurrentRange(): string
    {
        return $this->getDashboardContext()->getRange();
    }

    public function IsCompare(): bool
    {
        return $this->getDashboardContext()->isCompare();
    }

    public function IsCustomRange(): bool
    {
        return $this->getDashboardContext()->getRange() === DashboardContext::RANGE_CUSTOM;
    }

    public function FromDate(): string
    {
        return $this->getDashboardContext()->getFromDate();
    }

    public function ToDate(): string
    {
        return $this->getDashboardContext()->getToDate();
    }

    /**
     * When the figures were computed (v1 computes live on render; a short-TTL cache is a follow-up).
     */
    public function UpdatedAt(): string
    {
        return (string) DBDatetime::now()->Nice();
    }
}
