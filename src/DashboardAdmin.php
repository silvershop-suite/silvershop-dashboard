<?php

declare(strict_types=1);

namespace SilverShop\Dashboard;

use SilverShop\CmsUi\Forms\GridLayoutField;
use SilverShop\CmsUi\Forms\PanelField;
use SilverShop\Dashboard\Forms\DashboardChartField;
use SilverShop\Dashboard\Forms\DashboardKpiField;
use SilverShop\Dashboard\Forms\DashboardListField;
use SilverShop\Dashboard\Security\DashboardPermissionProvider;
use SilverShop\Dashboard\Widget\DashboardOrderListWidget;
use SilverShop\Dashboard\Widget\DashboardWidget;
use SilverShop\Dashboard\Widget\DashboardWidgetRegistry;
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

    /**
     * The panels, top to bottom by `sort`, each `width` columns of 12 (a row is full at 12). `false` leaves one out.
     * Built in: the tiles revenue, orders, aov, pending-fulfilment; the charts revenue-over-time, orders-over-time,
     * order-status-funnel, top-products. Any widget in {@see DashboardWidgetRegistry} can be listed by its identifier:
     * a list of orders ({@see DashboardOrderListWidget}) or a tile. A widget whose module isn't installed, or that the
     * member may not see, is left out.
     *
     * @var array<string, array{width?: int, sort?: int}|false|null>
     */
    private static array $panels = [
        'pending-fulfilment' => ['width' => 3, 'sort' => 10],
        'orders' => ['width' => 3, 'sort' => 20],
        'revenue' => ['width' => 3, 'sort' => 30],
        'aov' => ['width' => 3, 'sort' => 40],
        'orders-to-handle' => ['width' => 6, 'sort' => 50],
        'recent-orders' => ['width' => 6, 'sort' => 60],
        'low-stock' => ['width' => 3, 'sort' => 70],
        'reviews-to-moderate' => ['width' => 3, 'sort' => 80],
        'carts-recovered' => ['width' => 3, 'sort' => 90],
        'newsletter-signups' => ['width' => 3, 'sort' => 100],
        'revenue-over-time' => ['width' => 12, 'sort' => 110],
        'order-status-funnel' => ['width' => 6, 'sort' => 120],
        'top-products' => ['width' => 6, 'sort' => 130],
        'orders-over-time' => ['width' => 12, 'sort' => 140],
    ];

    private ?DashboardContext $dashboardContext = null;

    /**
     * getData() per widget for this request: a tile and a chart of the same widget ask once.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $widgetDataCache = [];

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
        $panels = [];
        $columns = [];
        foreach ($this->panelList() as $identifier => $width) {
            $panel = $this->buildPanel($identifier);
            if (!$panel instanceof PanelField) {
                continue;
            }
            $panels[] = $panel;
            $columns[$panel->getName()] = ['xs' => $width];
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
     * The panels to show, in order: identifier => width (1 to 12), from {@see self::$panels}.
     *
     * @return array<string, int>
     */
    public function panelList(): array
    {
        $entries = [];
        $position = 0;
        foreach ((array) static::config()->get('panels') as $identifier => $settings) {
            if (!is_array($settings)) {
                continue;
            }
            $width = max(1, min(12, (int) ($settings['width'] ?? 6)));
            $entries[] = [(int) ($settings['sort'] ?? 1000), $position++, (string) $identifier, $width];
        }
        usort($entries, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $list = [];
        foreach ($entries as [, , $identifier, $width]) {
            $list[$identifier] = $width;
        }

        return $list;
    }

    /**
     * The panel for one identifier, or null when there is none to show (unknown, module not installed, no access).
     */
    private function buildPanel(string $identifier): ?PanelField
    {
        $name = 'ssd_' . str_replace('-', '_', $identifier);
        $kpis = [
            'revenue' => [_t(self::class . '.KPI_REVENUE', 'Revenue'), _t(self::class . '.CAP_REVENUE', 'Paid-order revenue')],
            'orders' => [_t(self::class . '.KPI_ORDERS', 'Orders'), _t(self::class . '.CAP_ORDERS', 'Paid orders, excl. carts & cancelled')],
            'aov' => [_t(self::class . '.KPI_AOV', 'Average order value'), _t(self::class . '.CAP_AOV', 'Revenue ÷ paid orders')],
            'pending-fulfilment' => [_t(self::class . '.KPI_PENDING', 'Pending fulfilment'), _t(self::class . '.CAP_PENDING', 'awaiting dispatch →')],
        ];
        if (isset($kpis[$identifier])) {
            [$title, $caption] = $kpis[$identifier];
            $field = $this->kpiField($identifier, $title, $caption);
            if ($identifier === 'pending-fulfilment') {
                $field->setNotePill(_t(self::class . '.NOTE_PENDING', 'Paid + Processing'), 'neutral');
            }

            return $this->panel($name, $title, $field, true);
        }

        $charts = [
            'revenue-over-time' => [_t(self::class . '.REVENUE_OVER_TIME', 'Revenue over time'), fn () => $this->revenueChartField()],
            'orders-over-time' => [_t(self::class . '.ORDERS_OVER_TIME', 'Orders over time'), fn () => $this->ordersOverTimeChartField()],
            'order-status-funnel' => [_t(self::class . '.ORDER_STATUS_FUNNEL', 'Order status funnel'), fn () => $this->funnelChartField()],
            'top-products' => [_t(self::class . '.TOP_PRODUCTS', 'Top products'), fn () => $this->topProductsChartField()],
        ];
        if (isset($charts[$identifier])) {
            [$title, $build] = $charts[$identifier];

            return $this->panel($name, $title, $build());
        }

        $widget = Injector::inst()->get(DashboardWidgetRegistry::class)->get($identifier);
        if (!$widget instanceof DashboardWidget || !$widget->canView(Security::getCurrentUser())) {
            return null;
        }
        if ($widget instanceof DashboardOrderListWidget) {
            $panel = $this->panel($name, $widget->getTitle(), $this->orderListField($widget));
            $panel->setActions(
                '<a href="' . AdminRootController::admin_url('orders') . '" class="ssd-panel__action">'
                . _t(self::class . '.ALL_ORDERS', 'All orders →') . '</a>'
            );

            return $panel;
        }

        return $this->panel($name, $widget->getTitle(), $this->gatedKpiField($widget), true);
    }

    /**
     * A card with one component in it; a tile renders its own label, so its head bar is hidden.
     */
    private function panel(string $name, string $title, FormField $body, bool $tile = false): PanelField
    {
        $panel = PanelField::create($name, $title);
        $panel->push($body);
        if ($tile) {
            $panel->addExtraClass('ssd-panel--kpi');
        }

        return $panel;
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
    /**
     * @return array<string, mixed>
     */
    private function widgetData(string $identifier): array
    {
        if (!array_key_exists($identifier, $this->widgetDataCache)) {
            $widget = Injector::inst()->get(DashboardWidgetRegistry::class)->get($identifier);
            $this->widgetDataCache[$identifier] = $widget instanceof DashboardWidget
                ? $widget->getData($this->getDashboardContext())
                : [];
        }

        return $this->widgetDataCache[$identifier];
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
            $data = $this->widgetData($widgetIdentifier);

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
        $data = $this->widgetData($widget->getIdentifier());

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
    private function orderListField(DashboardOrderListWidget $widget): DashboardListField
    {
        return DashboardListField::create('list_' . str_replace('-', '_', $widget->getIdentifier()))
            ->setList($widget->orders($this->getDashboardContext()))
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
            ->setEmptyText($widget->getEmptyText());
    }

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
