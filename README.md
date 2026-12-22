# silvershop-suite/dashboard

A **pro CMS admin dashboard** for [SilverShop](https://github.com/silvershop/silvershop-core) (SilverStripe
CMS 6): an at-a-glance overview of the shop with **live KPI cards, sparklines and charts** over cheap,
indexed order aggregates, driven by a **date-range + compare-to-previous** control.

![The dashboard: tiles, the To do and Newest orders lists, module tiles and charts](docs/images/dashboard.png)

It is the suite's first `LeftAndMain` admin section (every other admin is a `ModelAdmin`). It opens to a
responsive grid of widget **cards** — revenue trend, orders, average order value, pending fulfilment, the
order lists To do and Newest orders, the order-status funnel and top products — and **surfaces / drills through to**
`silvershop-suite/reports`, `silvershop-suite/analytics` and `silvershop-suite/order-admin` rather than replacing them.

Every widget is a **guarded provider**: it renders only when its backing data source is installed *and*
the member may see it. The **core baseline** (the seven widgets above) works with nothing but
`silvershop/core`; feature modules (stock, reviews, analytics, …) light up their own widget when present.

Built on **[silvershop-suite/cms-ui](https://packagist.org/packages/silvershop-suite/cms-ui)** — the dashboard is a
thin skin on cms-ui's tokens (`--ss-panel-*`, `--ss-gutter`, `--ss-badge-*`), so it blends with the stock
admin and inherits its **dark mode** for free. Charts are drawn with **Chart.js** (MIT).

## Requirements

- PHP `^8.3`
- `silverstripe/framework` `^6.0`, `silverstripe/admin` `^3.0`
- `silvershop/core` `^6`
- `silvershop-suite/cms-ui` `^6`

## Installation

```bash
composer require silvershop-suite/dashboard
```

Then run `dev/build?flush=1`. A **Dashboard** entry appears near the top of the CMS menu for any member
with the *Access the shop dashboard* permission (`SHOP_ACCESS_Dashboard`); `ADMIN` and "access all CMS
sections" see it automatically.

Charts are drawn with Chart.js 4.4.1 (MIT), included in `client/thirdparty/` with its licence, so the CMS needs no
outside request. Without JavaScript each chart shows its numbers as a table.

## Which panels, in which order

Every shop chooses its panels in YAML: which ones, their order (`sort`, low first) and their width (`width`, of 12;
a row is full at 12). `false` leaves one out.

```yaml
SilverShop\Dashboard\DashboardAdmin:
  panels:
    revenue-over-time: false                  # no revenue chart
    top-products: { width: 12, sort: 15 }     # the top products right under the tiles
```

By default: four tiles (to fulfil, orders, revenue, average order value), then the lists **To do** (paid or being
processed, oldest first) and **Newest orders** (every status, newest first), then the tiles of installed modules, then the charts.

| Identifier | Panel |
|---|---|
| `pending-fulfilment`, `orders`, `revenue`, `aov` | tiles with the number for the chosen period |
| `orders-to-handle`, `recent-orders` | lists of orders |
| `low-stock`, `reviews-to-moderate`, `carts-recovered`, `newsletter-signups` | tiles of silvershop/stock, reviews, abandoned-cart, newsletter; only when the module is installed and the member may open its CMS section |
| `revenue-over-time`, `orders-over-time`, `order-status-funnel`, `top-products` | charts |

A list of your own, for example the orders for a workshop:

```yaml
SilverStripe\Core\Injector\Injector:
  App\Dashboard\WorkshopOrders:
    class: SilverShop\Dashboard\Widget\Core\OrderListWidget
    properties:
      Identifier: workshop-orders
      Title: 'Workshops'
      Categories: [workshops]          # URL segments or IDs of product categories
      Statuses: [Paid, Processing]     # empty: every placed order
      Sort: oldest                     # or newest
      Limit: 8
SilverShop\Dashboard\Widget\DashboardWidgetRegistry:
  widgets:
    workshop-orders: '%$App\Dashboard\WorkshopOrders'
SilverShop\Dashboard\DashboardAdmin:
  panels:
    workshop-orders: { width: 6, sort: 55 }
```

## How it works

- **`DashboardAdmin`** (`LeftAndMain`, `url_segment = shop-dashboard`) renders a **custom content
  template** (`DashboardAdmin_Content.ss`) — not an edit form. In SS6 the content region is produced by
  `getTemplatesWithSuffix('_Content')` for both the full-page load (`LeftAndMain.ss` → `$Content`) and the
  in-app PJAX `Content` fragment, so this one template drives both.
- The date-range control is a plain `GET` form (`?range=today|7d|30d|custom&from=&to=&compare=1`). The
  request builds one **`DashboardContext`** (current window + previous window + compare flag), passed to
  every widget.
- Each widget computes **one cheap, indexed aggregate** (a single `SQLSelect` `SUM`/`COUNT`/`GROUP BY`, or
  one bounded ORM list) — never an ORM list to count — mirroring core's own report query shapes
  (`ShopSalesReport`, `BestSellersByRevenueReport`, `OrdersByStatusReport`).
- Widget data is emitted into the page as inert `<script type="application/json">` blocks;
  `client/js/dashboard.js` reads them and mounts Chart.js via `jQuery.entwine` (so charts redraw/tear down
  cleanly across PJAX swaps).
- **`/admin` lands here.** Installing this module makes the Dashboard the CMS landing section — it sets
  `SilverStripe\Admin\AdminRootController.default_panel` to `DashboardAdmin`, loaded `After` silverstripe/cms'
  `cmsdefaultadmin` block (which otherwise points `/admin` at the Pages section). To keep Pages (or any other
  section) as the landing, override `default_panel` back in your own app config. Note the Dashboard requires
  the `SHOP_ACCESS_Dashboard` permission, so give it to CMS users who should land here, or point them at a
  different default panel.

## Extending: contribute your own widget

Other modules add dashboard widgets **without touching this one**. Implement
`SilverShop\Dashboard\Widget\DashboardWidget` (or extend `AbstractWidget` for the money/delta/aggregate
helpers), register it from your module's own `_config`, guarded by `moduleexists`, and give it a place under
`DashboardAdmin.panels`. A widget that implements `DashboardOrderListWidget` shows as a list of orders; any other
widget as a tile with its `valueFormatted`, `caption` and `note`.

```php
namespace SilverShop\Stock\Dashboard;

use SilverShop\Dashboard\Widget\AbstractWidget;
use SilverShop\Dashboard\DashboardContext;
use SilverStripe\ORM\FieldType\DBHTMLText;

class LowStockWidget extends AbstractWidget
{
    public function getIdentifier(): string { return 'low-stock'; }
    public function getTitle(): string { return _t(self::class . '.TITLE', 'Low / out of stock'); }
    public function getColumns(): int { return 6; }

    public function isAvailable(): bool
    {
        return class_exists(\SilverShop\Stock\ProductWarehouseStock::class);
    }

    public function getData(DashboardContext $context): array { /* one indexed aggregate */ return []; }
    public function forTemplate(DashboardContext $context): DBHTMLText { /* render a card */ }
}
```

```yaml
# in silvershop/stock's _config
---
Name: silvershop-stock-dashboard
Only:
  moduleexists: 'silvershop/stock'
---
SilverShop\Dashboard\Widget\DashboardWidgetRegistry:
  widgets:
    low-stock: '%$SilverShop\Stock\Dashboard\LowStockWidget'
```

The contract:

| Method | Purpose |
| --- | --- |
| `getIdentifier(): string` | Stable machine key (registry key, JSON `data-widget` hook). |
| `getTitle(): string` | Translatable card title. |
| `getColumns(): int` | Column span on the 12-column grid (1–12). |
| `isAvailable(): bool` | Install gate — `moduleexists` / `class_exists`. Core widgets return `true`. |
| `requiredPermission(): ?string` | Permission code to view, or `null` for "anyone who can open the section". |
| `canView(?Member): bool` | `isAvailable()` **and** the permission check. The registry filters on this. |
| `getData(DashboardContext): array` | The computed, JSON-serialisable payload. Must run on an empty DB. |
| `forTemplate(DashboardContext): DBHTMLText` | The rendered card markup. |

The registry (`DashboardWidgetRegistry`, the same `Configurable` + `Injectable` idiom as the suite's
other provider registries) exposes `all()` (every registered widget), `get($id)` and `available($member)`
(the filtered list the section renders).

## Not built yet

- **Per-user layout**: each member showing, hiding and ordering panels, drag and drop. The layout per shop is the
  `panels` setting above.
- **Refresh per panel** and an optional interval, instead of reloading the page.
- **Cached numbers**: every panel counts live for now (each widget once per page).
- **Compare** with the same period last year, **export** per panel, a scheduled **email**.
- **Several currencies**: one base currency is assumed.

The dashboard is the page the CMS opens on. To open on Pages again:
`SilverStripe\Admin\AdminRootController.default_panel: SilverStripe\CMS\Controllers\CMSMain`.

## Credits

Built and maintained by **Remy Vaartjes** (<remy@xd.nl>) — part of the **SilverShop-Suite**.

## Licence

BSD-3-Clause. © 2026 Remy Vaartjes and the SilverShop-Suite Contributors.
